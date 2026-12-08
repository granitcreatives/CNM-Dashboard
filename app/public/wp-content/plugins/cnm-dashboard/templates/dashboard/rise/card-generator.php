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

<div class="cnm-rise-wrapper" id="riseCardGeneratorWrapper" style="max-width:1500px; margin:0 auto; padding:0 20px; box-sizing:border-box;">

    <!-- ═══════════════════════════════════════
         1. CLEAN TOP HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:20px;">
        <div class="cnm-rise-header-left">
            <h1 class="cnm-rise-title" style="font-size:28px; font-weight:800; color:#FFFFFF; margin:0;">RISE Card Generator™</h1>
            <p class="cnm-rise-subtitle" style="color:rgba(255,255,255,0.7); font-size:14px; margin:4px 0 0 0;">
                Your personal exam-day operating system. Always with you under pressure.
            </p>
        </div>

        <div class="cnm-rise-header-right" style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <!-- Auto-save status -->
            <div style="display:flex; align-items:center; gap:6px; background:rgba(255,255,255,0.05); padding:6px 12px; border-radius:6px; border:1px solid rgba(255,255,255,0.1);">
                <span style="width:8px; height:8px; border-radius:50%; background:#10B981; display:inline-block;" id="draftStatusDot"></span>
                <span style="font-size:12px; color:rgba(255,255,255,0.8); font-weight:600;" id="riseCardDraftStatusText">Auto-Saved</span>
            </div>

            <!-- Version History Switcher -->
            <select id="riseCardVersionHistorySelect" style="background:rgba(15,23,42,0.9); border:1px solid rgba(245,158,11,0.4); color:#F59E0B; font-size:12px; font-weight:700; padding:6px 12px; border-radius:6px; cursor:pointer;" onchange="handleVersionSelect(this.value);">
                <option value="draft">Active Draft</option>
            </select>
        </div>
    </div>

    <!-- RECOVERABLE ERROR BANNER -->
    <div id="riseCardErrorBanner" class="cnm-tool-error-state" style="display:none; background:rgba(239,68,68,0.15); border:1px solid #EF4444; color:#FCA5A5; padding:14px 18px; border-radius:8px; margin-bottom:20px; align-items:center; justify-content:space-between; gap:12px;">
        <div style="display:flex; align-items:center; gap:10px;">
            <span style="font-size:18px;">⚠️</span>
            <span id="riseCardErrorMsg" style="font-size:13px; font-weight:600;">Failed to load RISE Card data.</span>
        </div>
        <button type="button" id="riseCardRetryBtn" onclick="window.loadRiseCardData()" class="cnm-btn-sm" style="background:#EF4444; color:#FFF; border:none; padding:6px 14px; border-radius:6px; font-weight:700; cursor:pointer;">
            Retry
        </button>
    </div>

    <!-- READ-ONLY HISTORICAL BANNER (Hidden by default) -->
    <div id="riseCardReadonlyBanner" class="cnm-alert cnm-alert-warning" style="display:none; background:rgba(245,158,11,0.15); border:1px solid #F59E0B; color:#FDE68A; padding:12px 16px; border-radius:8px; margin-bottom:20px; font-size:13px; justify-content:space-between; align-items:center;">
        <div>
            <strong>🔒 READ-ONLY CARD:</strong> Viewing saved historical snapshot (<span id="lblReadonlyVersion">v1</span>). Historical cards are preserved and never recalculated.
        </div>
        <button type="button" class="cnm-btn-sm btn-gold" style="background:#F59E0B; color:#0F172A; border:none; padding:6px 12px; border-radius:6px; font-weight:700; cursor:pointer;" onclick="switchCardToDraft();">
            ✏️ Return to Edit Draft
        </button>
    </div>

    <!-- SUCCESS TOAST BANNER (Hidden by default) -->
    <div id="riseCardSuccessBanner" class="cnm-alert cnm-alert-success" style="display:none; background:rgba(16,185,129,0.15); border:1px solid #10B981; color:#A7F3D0; padding:12px 16px; border-radius:8px; margin-bottom:20px; font-size:13px; justify-content:space-between; align-items:center;">
        <span id="riseCardSuccessMessage">🎉 Success! Your RISE Card is saved and ready.</span>
        <button type="button" style="background:none; border:none; color:#A7F3D0; font-size:16px; cursor:pointer;" onclick="document.getElementById('riseCardSuccessBanner').style.display='none';">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. CLEAN 3-STEP WORKFLOW BAR
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-steps-bar" style="display:grid; grid-template-columns: repeat(3, 1fr); gap:12px; margin-bottom:28px; padding:12px; background:rgba(15,23,42,0.6); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
        <div class="cnm-step-item active" id="stepBar1" onclick="navigateToWorkflowStage(1);" style="cursor:pointer; display:flex; align-items:center; gap:10px; padding:10px 14px; border-radius:8px; transition:all 0.2s; background:rgba(245,158,11,0.15); border:1px solid #F59E0B;">
            <span class="cnm-step-num" style="width:26px; height:26px; border-radius:50%; background:#F59E0B; color:#0F172A; font-weight:800; display:flex; align-items:center; justify-content:center; font-size:12px;">1</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title" style="font-weight:700; color:#FFFFFF; font-size:13px;">Fill Your Details</div>
                <div class="cnm-step-sub" style="font-size:11px; color:rgba(255,255,255,0.6);">Personalize Card</div>
            </div>
        </div>

        <div class="cnm-step-item" id="stepBar2" onclick="navigateToWorkflowStage(2);" style="cursor:pointer; display:flex; align-items:center; gap:10px; padding:10px 14px; border-radius:8px; transition:all 0.2s;">
            <span class="cnm-step-num" style="width:26px; height:26px; border-radius:50%; background:rgba(255,255,255,0.15); color:#FFFFFF; font-weight:800; display:flex; align-items:center; justify-content:center; font-size:12px;">2</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title" style="font-weight:700; color:#FFFFFF; font-size:13px;">Preview Card</div>
                <div class="cnm-step-sub" style="font-size:11px; color:rgba(255,255,255,0.6);">Review Front & Back</div>
            </div>
        </div>

        <div class="cnm-step-item" id="stepBar3" onclick="navigateToWorkflowStage(3);" style="cursor:pointer; display:flex; align-items:center; gap:10px; padding:10px 14px; border-radius:8px; transition:all 0.2s;">
            <span class="cnm-step-num" style="width:26px; height:26px; border-radius:50%; background:rgba(255,255,255,0.15); color:#FFFFFF; font-weight:800; display:flex; align-items:center; justify-content:center; font-size:12px;">3</span>
            <div class="cnm-step-info">
                <div class="cnm-step-title" style="font-weight:700; color:#FFFFFF; font-size:13px;">Save & Download</div>
                <div class="cnm-step-sub" style="font-size:11px; color:rgba(255,255,255,0.6);">Print Pocket Card</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. FULL-WIDTH PERSONALIZATION FORM
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" id="colDetailsSection" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.1); border-radius:14px; margin-bottom:36px;">
        
        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:20px; border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:14px;">
            <div>
                <h2 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 4px 0; letter-spacing:0.5px;">
                    PERSONALIZE YOUR RISE CARD
                </h2>
                <p style="font-size:13px; color:rgba(255,255,255,0.7); margin:0;">
                    Build the simple system you will carry into your exam.
                </p>
            </div>
            <button type="button" style="background:rgba(245,158,11,0.15); border:1px solid #F59E0B; color:#F59E0B; font-size:12px; font-weight:700; padding:6px 14px; border-radius:6px; cursor:pointer;" onclick="prefillFromIntelligence();">
                ⚡ Auto-Fill from Intelligence
            </button>
        </div>

        <!-- FORM GRID (DESKTOP: 2 COLUMNS, MOBILE: 1 COLUMN) -->
        <div class="cnm-rise-form-grid" style="display:grid; grid-template-columns: repeat(2, 1fr); gap:20px;">
            
            <!-- ROW 1 -->
            <div class="cnm-form-group">
                <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85); display:block; margin-bottom:6px;">Your Name</label>
                <input type="text" id="riseCardNameInput" class="cnm-input" value="<?php echo esc_attr($studentNameRaw); ?>" style="width:100%; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">
            </div>

            <div class="cnm-form-group">
                <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85); display:block; margin-bottom:6px;">Target Exam</label>
                <input type="text" id="riseCardExamInput" class="cnm-input" value="<?php echo esc_attr($targetExam); ?>" style="width:100%; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">
            </div>

            <!-- ROW 2 -->
            <div class="cnm-form-group">
                <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85); display:block; margin-bottom:6px;">Target Score / Rank</label>
                <input type="text" id="riseCardTargetInput" class="cnm-input" value="Top 1% Rank (99.0+ Percentile)" style="width:100%; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">
            </div>

            <div class="cnm-form-group">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85);">Biggest Trigger</label>
                    <span id="lblTriggerSourceBadge" style="font-size:10px; padding:2px 8px; border-radius:4px; background:rgba(16,185,129,0.2); color:#10B981; font-weight:700;">Derived</span>
                </div>
                <input type="text" id="riseCardTriggerInput" class="cnm-input" value="Difficult Questions in Test" style="width:100%; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">
            </div>

            <!-- ROW 3 -->
            <div class="cnm-form-group">
                <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85); display:block; margin-bottom:6px;">Anchor Breath</label>
                <select id="riseCardBreathInput" class="cnm-input" style="width:100%; background:rgba(15,23,42,0.95); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">
                    <option value="4-4-4 Box Breathing" selected>4-4-4 Box Breathing</option>
                    <option value="Deep Physiological Sigh">Deep Physiological Sigh</option>
                    <option value="5-Second Hold Reset">5-Second Hold Reset</option>
                    <option value="Tactical Grounding 5-4-3-2-1">Tactical Grounding 5-4-3-2-1</option>
                </select>
            </div>

            <div class="cnm-form-group">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85);">Performance Mantra</label>
                    <span id="mantraCharCounter" style="font-size:11px; color:rgba(255,255,255,0.5);">0/120</span>
                </div>
                <textarea id="riseCardMantraInput" class="cnm-input" maxlength="120" style="width:100%; height:45px; resize:none; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:8px 12px; border-radius:8px; font-size:13px; box-sizing:border-box;">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</textarea>
            </div>

            <!-- ROW 4: RECOVERY PLAN (FULL WIDTH) -->
            <div class="cnm-form-group" style="grid-column: 1 / -1;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <label style="font-size:12px; font-weight:700; color:rgba(255,255,255,0.85);">Recovery Plan Sequence</label>
                    <span id="lblRecoverySourceBadge" style="font-size:10px; padding:2px 8px; border-radius:4px; background:rgba(16,185,129,0.2); color:#10B981; font-weight:700;">Derived</span>
                </div>
                <textarea id="riseCardRecoveryInput" class="cnm-input" style="width:100%; height:55px; resize:none; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:10px 14px; border-radius:8px; font-size:13px; box-sizing:border-box;">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</textarea>
                
                <!-- CUSTOM OVERWRITE OPTION PROMPT (Hidden by default) -->
                <div id="recoveryUpdatePrompt" style="display:none; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3); border-radius:6px; padding:8px 12px; margin-top:8px; justify-content:space-between; align-items:center;">
                    <span style="font-size:11px; color:#FDE68A;">Update recovery plan for this breathing technique?</span>
                    <div style="display:flex; gap:8px;">
                        <button type="button" style="background:#F59E0B; color:#0F172A; border:none; padding:4px 10px; border-radius:4px; font-size:11px; font-weight:800; cursor:pointer;" onclick="applyAnchorRecoveryUpdate();">Update Plan</button>
                        <button type="button" style="background:rgba(255,255,255,0.1); color:#FFF; border:none; padding:4px 10px; border-radius:4px; font-size:11px; cursor:pointer;" onclick="dismissAnchorRecoveryPrompt();">Keep My Plan</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- FORM BOTTOM FOOTER WITH AUTOSAVE INDICATOR -->
        <div style="display:flex; justify-content:flex-end; align-items:center; margin-top:16px; pt-12; border-top:1px solid rgba(255,255,255,0.08);">
            <span style="font-size:12px; color:rgba(255,255,255,0.6); display:inline-flex; align-items:center; gap:6px;">
                <span style="width:7px; height:7px; border-radius:50%; background:#10B981; display:inline-block;"></span>
                ✓ All changes auto-saved to draft
            </span>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         4. DEDICATED CARD PREVIEW SECTION (FRONT & BACK SIDE-BY-SIDE)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" id="colPreviewSection" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.1); border-radius:14px; margin-bottom:36px;">
        
        <div style="text-align:center; margin-bottom:28px;">
            <h2 style="font-size:20px; font-weight:800; color:#FFFFFF; margin:0 0 4px 0; letter-spacing:0.5px;">
                YOUR RISE CARD
            </h2>
            <p style="font-size:13px; color:rgba(255,255,255,0.7); margin:0;">
                Preview the card you will carry into your exam.
            </p>
        </div>

        <!-- FRONT + BACK CARDS SIDE BY SIDE -->
        <div style="display:flex; justify-content:center; align-items:center; gap:36px; flex-wrap:wrap; margin-bottom:32px;">

            <!-- FRONT OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div style="display:flex; flex-direction:column; align-items:center;">
                <div style="font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1px; margin-bottom:8px; text-transform:uppercase;">
                    FRONT OF CARD
                </div>
                <div id="pocketCardFrontContainer" class="cnm-pocket-card front" style="width:380px; max-width:100%; min-height:230px; background:linear-gradient(145deg, #090E1A 0%, #151D2A 100%); border:1.5px solid rgba(245,158,11,0.6); border-radius:12px; padding:20px; box-shadow:0 12px 32px rgba(0,0,0,0.5); color:#FFFFFF; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; box-sizing:border-box;">
                    
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:8px; margin-bottom:14px;">
                        <span style="font-size:9.5px; font-weight:800; letter-spacing:1.5px; color:#F59E0B;">CNM STUDENT OS</span>
                        <span style="font-size:11px; font-weight:900; letter-spacing:1px; color:#FFFFFF;">— RISE PROTOCOL —</span>
                    </div>

                    <div class="cnm-rise-letters-grid" style="display:flex; flex-direction:column; gap:10px;">
                        <div class="cnm-letter-row" style="display:flex; align-items:flex-start; gap:10px;">
                            <span class="cnm-letter-badge" style="width:24px; height:24px; border-radius:4px; background:#F59E0B; color:#0F172A; font-weight:900; font-size:13px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">R</span>
                            <div style="font-size:11.5px; line-height:1.4; color:rgba(255,255,255,0.95);">
                                <strong style="color:#F59E0B; font-weight:800;">REST:</strong> <span id="previewFrontR">Trust your preparation. Let go of perfection.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row" style="display:flex; align-items:flex-start; gap:10px;">
                            <span class="cnm-letter-badge" style="width:24px; height:24px; border-radius:4px; background:#F59E0B; color:#0F172A; font-weight:900; font-size:13px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">I</span>
                            <div style="font-size:11.5px; line-height:1.4; color:rgba(255,255,255,0.95);">
                                <strong style="color:#F59E0B; font-weight:800;">INTENTION:</strong> <span id="previewFrontI">I will stay calm. I will stay logical. I will keep moving.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row" style="display:flex; align-items:flex-start; gap:10px;">
                            <span class="cnm-letter-badge" style="width:24px; height:24px; border-radius:4px; background:#F59E0B; color:#0F172A; font-weight:900; font-size:13px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">S</span>
                            <div style="font-size:11.5px; line-height:1.4; color:rgba(255,255,255,0.95);">
                                <strong style="color:#F59E0B; font-weight:800;">STRATEGY:</strong> <span id="previewFrontS">Easy questions first. Use TQ protocol. Manage time.</span>
                            </div>
                        </div>
                        <div class="cnm-letter-row" style="display:flex; align-items:flex-start; gap:10px;">
                            <span class="cnm-letter-badge" style="width:24px; height:24px; border-radius:4px; background:#F59E0B; color:#0F172A; font-weight:900; font-size:13px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">E</span>
                            <div style="font-size:11.5px; line-height:1.4; color:rgba(255,255,255,0.95);">
                                <strong style="color:#F59E0B; font-weight:800;">EXECUTE:</strong> <span id="previewFrontE">One question at a time. Focus on what I can control.</span>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:14px; border-top:1px dashed rgba(255,255,255,0.15); padding-top:8px; text-align:center; font-size:10px; font-weight:800; color:#F59E0B; letter-spacing:0.5px;">
                        "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
                    </div>
                </div>
            </div>

            <!-- BACK OF CARD CONTAINER (3.5" x 2" Ratio) -->
            <div style="display:flex; flex-direction:column; align-items:center;">
                <div style="font-size:11px; font-weight:800; color:rgba(255,255,255,0.7); letter-spacing:1px; margin-bottom:8px; text-transform:uppercase;">
                    BACK OF CARD
                </div>
                <div id="pocketCardBackContainer" class="cnm-pocket-card back" style="width:380px; max-width:100%; min-height:230px; background:linear-gradient(145deg, #090E1A 0%, #151D2A 100%); border:1.5px solid rgba(255,255,255,0.2); border-radius:12px; padding:18px; box-shadow:0 12px 32px rgba(0,0,0,0.5); color:#FFFFFF; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; box-sizing:border-box;">
                    
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:6px; margin-bottom:10px;">
                        <span id="previewCardName" style="font-size:12px; font-weight:800; color:#F59E0B;"><?php echo esc_html($studentNameRaw); ?></span>
                        <span id="previewCardExam" style="font-size:11px; font-weight:600; color:rgba(255,255,255,0.6);"><?php echo esc_html($targetExam); ?></span>
                    </div>

                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <div>
                            <span style="font-size:9px; font-weight:800; color:#F59E0B; letter-spacing:0.5px; display:block;">💬 MY MANTRA</span>
                            <div id="previewCardMantra" style="font-size:11px; color:#FFF; font-weight:600; line-height:1.3;">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</div>
                        </div>
                        <div>
                            <span style="font-size:9px; font-weight:800; color:#EF4444; letter-spacing:0.5px; display:block;">⚠️ MY TRIGGER</span>
                            <div id="previewCardTrigger" style="font-size:11px; color:#FFF; font-weight:600;">Difficult Questions in Test</div>
                        </div>
                        <div>
                            <span style="font-size:9px; font-weight:800; color:#3B82F6; letter-spacing:0.5px; display:block;">🫁 ANCHOR BREATH</span>
                            <div id="previewCardBreath" style="font-size:11px; color:#FFF; font-weight:600;">4-4-4 Box Breathing</div>
                        </div>
                        <div>
                            <span style="font-size:9px; font-weight:800; color:#10B981; letter-spacing:0.5px; display:block;">🔄 RECOVERY PLAN</span>
                            <div id="previewCardRecovery" style="font-size:11px; color:#FFF; font-weight:600; line-height:1.3;">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</div>
                        </div>
                    </div>

                    <div style="margin-top:10px; border-top:1px dashed rgba(255,255,255,0.15); padding-top:6px; text-align:center; font-size:9px; font-weight:700; color:rgba(255,255,255,0.6);">
                        I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
                    </div>
                </div>
            </div>

        </div>

        <!-- ═══════════════════════════════════════
             5. CARD ACTIONS (DIRECTLY BELOW CARDS)
        ════════════════════════════════════════ -->
        <div id="colActionsSection" style="max-width:520px; margin:0 auto; text-align:center;">
            
            <!-- ONE PRIMARY ACTION BUTTON -->
            <button type="button" id="btnFinalizeCard" style="width:100%; background:linear-gradient(135deg, #F59E0B 0%, #D97706 100%); color:#0F172A; border:none; padding:14px; border-radius:10px; font-weight:800; font-size:15px; cursor:pointer; margin-bottom:14px; box-shadow:0 6px 20px rgba(245,158,11,0.35); transition:all 0.2s;" onclick="finalizeCardVersion();">
                🚀 Save My RISE Card
            </button>

            <!-- SECONDARY ACTION BUTTONS -->
            <div style="display:flex; gap:10px; margin-bottom:20px;">
                <button type="button" style="flex:1; background:rgba(255,255,255,0.08); color:#FFF; border:1px solid rgba(255,255,255,0.2); padding:10px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer;" onclick="downloadPDFCard();">
                    📥 Download PDF
                </button>
                <button type="button" style="flex:1; background:rgba(255,255,255,0.08); color:#FFF; border:1px solid rgba(255,255,255,0.2); padding:10px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer;" onclick="window.print();">
                    🖨️ Print Card
                </button>
                <button type="button" style="flex:1; background:rgba(255,255,255,0.08); color:#FFF; border:1px solid rgba(255,255,255,0.2); padding:10px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer;" onclick="openShareModal();">
                    🔗 Share Link
                </button>
            </div>

            <!-- EXPANDABLE RECOMMENDATION RATIONALE -->
            <div style="margin-bottom:16px;">
                <a href="#" onclick="toggleExplainability(); return false;" style="font-size:12px; color:#F59E0B; text-decoration:none; font-weight:600; display:inline-flex; align-items:center; gap:4px;">
                    🧠 Why this was recommended <span id="explainIcon">▼</span>
                </a>
                <div id="explainContent" style="display:none; margin-top:10px; font-size:12px; color:rgba(255,255,255,0.75); line-height:1.5; background:rgba(0,0,0,0.4); padding:14px; border-radius:8px; border:1px solid rgba(255,255,255,0.1); text-align:left;">
                    <div id="explainTriggerText">Derived from your Panic Trigger Detector assessment.</div>
                    <div id="explainRecoveryText" style="margin-top:6px;">Based on your 5-step Panic Reset Protocol.</div>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR RISE CARD HISTORY (PERMANENT SERVER-BACKED SNAPSHOTS)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.1); border-radius:14px; margin-top:36px; margin-bottom:40px;">
        <div style="border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:14px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h3 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 4px 0; letter-spacing:0.5px;">YOUR RISE CARD HISTORY</h3>
                <p style="font-size:13px; color:rgba(255,255,255,0.7); margin:0;">
                    Persistent history of all your finalized exam-day card snapshots.
                </p>
            </div>
            <span id="riseCardHistoryCountBadge" style="font-size:11px; padding:4px 12px; border-radius:12px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.4); color:#F59E0B; font-weight:700;">
                0 Saved Cards
            </span>
        </div>

        <div id="riseCardHistoryContainer" style="max-height:280px; overflow-y:auto; overflow-x:hidden; padding-right:6px;">
            <div id="riseCardHistoryGrid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap:16px;">
                <div style="grid-column:1/-1; text-align:center; padding:24px; color:rgba(255,255,255,0.5); font-size:13px;">
                    🎯 No finalized RISE cards saved yet. Complete your details above and click "Save My RISE Card" to create your v1 history record.
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════
     7. DEDICATED PRINT / PDF SHEET (HIDDEN IN BROWSER, VISIBLE ON PRINT)
════════════════════════════════════════ -->
<div id="riseCardPrintSheet" class="cnm-print-sheet" style="display:none;">
    <div class="cnm-print-card-box">
        <div class="cnm-print-card-header">RISE CARD — FRONT PROTOCOL</div>
        <div class="cnm-pocket-card front" style="border:2px solid #000000; padding:16px; background:#FFFFFF; color:#000000;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #000; padding-bottom:6px; margin-bottom:10px;">
                <span style="font-size:10px; font-weight:800; color:#000;">CNM STUDENT OS</span>
                <span style="font-size:11px; font-weight:900; color:#000;">— RISE PROTOCOL —</span>
            </div>
            <div style="display:flex; flex-direction:column; gap:8px; font-size:11px; color:#000;">
                <div><strong style="color:#000;">R — REST:</strong> <span id="printFrontR">Trust your preparation. Let go of perfection.</span></div>
                <div><strong style="color:#000;">I — INTENTION:</strong> <span id="printFrontI">I will stay calm. I will stay logical. I will keep moving.</span></div>
                <div><strong style="color:#000;">S — STRATEGY:</strong> <span id="printFrontS">Easy questions first. Use TQ protocol. Manage time.</span></div>
                <div><strong style="color:#000;">E — EXECUTE:</strong> <span id="printFrontE">One question at a time. Focus on what I can control.</span></div>
            </div>
            <div style="margin-top:12px; border-top:1px dashed #000; padding-top:6px; text-align:center; font-size:9.5px; font-weight:800; color:#000;">
                "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
            </div>
        </div>
    </div>

    <div class="cnm-print-card-box" style="margin-top:20px;">
        <div class="cnm-print-card-header">RISE CARD — BACK OPERATING SYSTEM</div>
        <div class="cnm-pocket-card back" style="border:2px solid #000000; padding:16px; background:#FFFFFF; color:#000000;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #000; padding-bottom:6px; margin-bottom:10px;">
                <span id="printCardName" style="font-size:12px; font-weight:800; color:#000;"><?php echo esc_html($studentNameRaw); ?></span>
                <span id="printCardExam" style="font-size:11px; font-weight:600; color:#000;"><?php echo esc_html($targetExam); ?></span>
            </div>
            <div style="display:flex; flex-direction:column; gap:6px; font-size:10.5px; color:#000;">
                <div><strong style="color:#000;">MY MANTRA:</strong> <span id="printCardMantra">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</span></div>
                <div><strong style="color:#000;">MY TRIGGER:</strong> <span id="printCardTrigger">Difficult Questions in Test</span></div>
                <div><strong style="color:#000;">MY ANCHOR BREATH:</strong> <span id="printCardBreath">4-4-4 Box Breathing</span></div>
                <div><strong style="color:#000;">MY RECOVERY PLAN:</strong> <span id="printCardRecovery">Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.</span></div>
            </div>
            <div style="margin-top:10px; border-top:1px dashed #000; padding-top:6px; text-align:center; font-size:9px; font-weight:800; color:#000;">
                I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
            </div>
        </div>
    </div>
</div>

<!-- SHARE MODAL -->
<div id="riseCardShareModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:99999; justify-content:center; align-items:center;">
    <div style="background:#0F172A; border:1px solid rgba(245,158,11,0.5); border-radius:12px; padding:24px; max-width:450px; width:90%; color:#FFF;">
        <h3 style="margin:0 0 8px 0; font-size:16px; color:#F59E0B;">🔗 Share RISE Card</h3>
        <p style="font-size:12px; color:rgba(255,255,255,0.7); margin-bottom:16px;">
            This sanitized link allows viewing only your card design (Front & Back). Private telemetry and scores are strictly hidden.
        </p>
        <input type="text" id="shareCardUrlInput" readonly style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:8px 12px; border-radius:6px; font-size:12px; margin-bottom:16px;">
        <div style="display:flex; justify-content:flex-end; gap:10px;">
            <button type="button" class="cnm-btn-sm" style="background:rgba(255,255,255,0.1); color:#FFF; border:none; padding:8px 14px; border-radius:6px; cursor:pointer;" onclick="closeShareModal();">Close</button>
            <button type="button" class="cnm-btn-sm btn-gold" style="background:#F59E0B; color:#0F172A; border:none; padding:8px 14px; border-radius:6px; font-weight:800; cursor:pointer;" onclick="copyShareUrl();">Copy Link</button>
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
                <div style="grid-column:1/-1; text-align:center; padding:24px; color:rgba(255,255,255,0.5); font-size:13px;">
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
                <div class="cnm-history-card-item" style="background:linear-gradient(145deg, rgba(15,23,42,0.9), rgba(30,41,59,0.9)); border:1px solid rgba(245,158,11,0.3); border-radius:10px; padding:16px 18px; display:flex; flex-direction:column; justify-content:space-between; transition:all 0.2s; box-shadow:0 4px 16px rgba(0,0,0,0.3);">
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:8px;">
                            <span style="font-size:12px; font-weight:800; color:#F59E0B;">RISE CARD • ${versionLabel}</span>
                            <span style="font-size:11px; color:rgba(255,255,255,0.5);">${dateStr}</span>
                        </div>
                        <div style="font-size:13px; font-weight:700; color:#FFF; margin-bottom:4px;">${exam}</div>
                        ${target ? `<div style="font-size:11px; color:rgba(255,255,255,0.7); margin-bottom:8px;">Target: ${target}</div>` : ''}
                        <div style="font-size:11px; color:rgba(255,255,255,0.85); margin-bottom:4px;">
                            <strong style="color:#EF4444;">Trigger:</strong> ${trigger}
                        </div>
                        <div style="font-size:11px; color:rgba(255,255,255,0.85);">
                            <strong style="color:#3B82F6;">Anchor:</strong> ${breath}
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
