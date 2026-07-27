<?php
/**
 * Component: REWIRE -> Power Zone Mental Operating System UI Presentation Template
 * 
 * Stoic & Mental Operating System Dashboard teaching students to focus energy strictly on what they can control.
 * Inspired by Apple Health, Stoic Journal, Headspace, Notion.
 * 
 * Features:
 * - 1. Header Bar with CNM Logo badge, Power Zone title, streak, avatar, program
 * - 2. 4 KPI Summary Cards (Power Zone Score SVG ring, Inside Control count, Released count, Daily Control Index)
 * - 3. Main Workspace Grid (Inside My Control green glass card | Animated Center Divider | Outside My Control neutral card)
 * - 4. Today's Control Actions Checklist Card
 * - 5. Release Ritual Reflection Card
 * - 6. Future-Ready AI Control Insights Slot
 * - 7. Large Motivational Banner Strip
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$streak = (int) ($dto->streakCount ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$readinessScore = $hasData ? (int) $dto->readinessScore : 84;
?>
<div class="cnm-power-zone-wrapper" id="rewirePowerZoneWrapper">

    <!-- 1. Header Bar -->
    <div class="cnm-pz-header-bar">
        <div style="display: flex; align-items: center; gap: 14px;">
            <div class="cnm-pz-icon-badge">⚡</div>
            <div>
                <h2 class="cnm-pz-main-title">Power Zone</h2>
                <p class="cnm-pz-sub-title">Focus your energy strictly on what you can control. Release the rest.</p>
            </div>
        </div>

        <div class="cnm-pz-header-telemetry">
            <div class="cnm-pz-chip">
                <span class="cnm-pz-chip-label">Day Streak</span>
                <span class="cnm-pz-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-pz-chip">
                <span class="cnm-pz-chip-label">Student Avatar</span>
                <span class="cnm-pz-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
            <div class="cnm-pz-chip">
                <span class="cnm-pz-chip-label">Current Program</span>
                <span class="cnm-pz-chip-val" style="color: #60A5FA;"><?php echo esc_html($targetExam); ?> OS</span>
            </div>
        </div>
    </div>

    <!-- 2. Four KPI Summary Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-top: 20px;">
        
        <!-- Power Zone Score Ring Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 18px; display: flex; align-items: center; gap: 16px; border-left: 4px solid var(--primary-emerald);">
            <div style="position: relative; width: 68px; height: 68px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <svg width="68" height="68" viewBox="0 0 68 68">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="6" fill="none" r="28" cx="34" cy="34"/>
                    <circle stroke="var(--primary-emerald)" stroke-width="6" fill="none" r="28" cx="34" cy="34" stroke-dasharray="176" stroke-dashoffset="<?php echo 176 - (176 * 84 / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
                <span style="position: absolute; font-size: 13px; font-weight: 800; color: var(--primary-emerald);">84%</span>
            </div>
            <div>
                <span class="cnm-label-small">Power Zone Score</span>
                <div style="font-size: 16px; font-weight: 800; color: var(--text-primary); margin-top: 2px;">Excellent Focus</div>
                <span style="font-size: 10.5px; color: var(--text-muted);">High Internal Locus</span>
            </div>
        </div>

        <!-- Inside Control -->
        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-emerald);">
            <span class="cnm-label-small">Inside Control</span>
            <div style="font-size: 26px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">6 Items</div>
            <span style="font-size: 11px; color: var(--text-muted);">Actionable Targets</span>
        </div>

        <!-- Released -->
        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid #60A5FA;">
            <span class="cnm-label-small">Released</span>
            <div style="font-size: 26px; font-weight: 800; color: #60A5FA; margin-top: 4px;">5 Items</div>
            <span style="font-size: 11px; color: var(--text-muted);">Consciously Detached</span>
        </div>

        <!-- Daily Control Index -->
        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-gold);">
            <span class="cnm-label-small">Daily Control Index</span>
            <div style="font-size: 26px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">92 / 100</div>
            <span style="font-size: 11px; color: var(--text-muted);">Stoic Efficiency Ratio</span>
        </div>

    </div>

    <!-- 3. Main Workspace Grid: Inside Control (Green Card) | Center Divider | Outside Control (Muted Card) -->
    <div class="cnm-pz-main-grid" style="margin-top: 20px;">
        
        <!-- LEFT PANEL: Inside My Control (Green Glass Card) -->
        <div class="cnm-card cnm-glass-card cnm-inside-control-card">
            <div class="cnm-card-header" style="border-bottom: 1px solid rgba(16,185,129,0.25); padding-bottom: 10px;">
                <div>
                    <span class="cnm-badge-emerald" style="font-size: 10px; padding: 2px 8px;">100% INTERNAL LOCUS</span>
                    <h3 class="cnm-title-section" style="color: var(--primary-emerald); margin-top: 4px;">🟢 Inside My Control</h3>
                </div>
                <span class="cnm-label-small" style="color: var(--primary-emerald);">Action Zone</span>
            </div>

            <p style="font-size: 12.5px; color: var(--text-secondary); margin: 12px 0 16px 0;">
                These are items you own 100%. Direct your entire mental bandwidth here.
            </p>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Today's Revision Execution</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Completing 45 mins Electrostatics notes</div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-power-planner')); ?>" class="cnm-btn cnm-btn--primary cnm-btn--small" style="background: var(--primary-emerald); border-color: var(--primary-emerald); color: #000; font-weight: 800;">
                        ▶ Take Action
                    </a>
                </div>

                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Learning Ledger Entry Review</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Logging diagnostic feedback from yesterday</div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-ledger')); ?>" class="cnm-btn cnm-btn--primary cnm-btn--small" style="background: var(--primary-emerald); border-color: var(--primary-emerald); color: #000; font-weight: 800;">
                        ▶ Take Action
                    </a>
                </div>

                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">90-Min Focus Block Session</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Zero distraction deep work session</div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus')); ?>" class="cnm-btn cnm-btn--primary cnm-btn--small" style="background: var(--primary-emerald); border-color: var(--primary-emerald); color: #000; font-weight: 800;">
                        ▶ Take Action
                    </a>
                </div>

                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Sleep & Recovery Protocol</div>
                        <div style="font-size: 11px; color: var(--text-muted);">7.5 hrs sleep baseline for memory consolidation</div>
                    </div>
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Sleep protocol confirmed.')">
                        ✓ Log Sleep
                    </button>
                </div>

                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Phone Usage Constraints</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Notifications muted during study window</div>
                    </div>
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Phone shield activated.')">
                        🔒 Mute Phone
                    </button>
                </div>

                <div class="cnm-control-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Mock Test Autopsy Engine</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Analyzing incorrect options & root causes</div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-autopsy')); ?>" class="cnm-btn cnm-btn--primary cnm-btn--small" style="background: var(--primary-emerald); border-color: var(--primary-emerald); color: #000; font-weight: 800;">
                        ▶ Take Action
                    </a>
                </div>
            </div>
        </div>

        <!-- Animated Center Divider -->
        <div class="cnm-pz-divider-col">
            <div class="cnm-pz-divider-line"></div>
            <div class="cnm-pz-divider-badge">⚡ VS 🕊️</div>
            <div class="cnm-pz-divider-line"></div>
        </div>

        <!-- RIGHT PANEL: Outside My Control (Neutral Grey Card) -->
        <div class="cnm-card cnm-glass-card cnm-outside-control-card">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <div>
                    <span class="cnm-label-small" style="color: var(--text-muted);">EXTERNAL FACTORS</span>
                    <h3 class="cnm-title-section" style="color: var(--text-muted); margin-top: 4px;">⚪ Outside My Control</h3>
                </div>
                <span class="cnm-label-small" style="color: var(--text-muted);">Awareness Only</span>
            </div>

            <p style="font-size: 12.5px; color: var(--text-muted); margin: 12px 0 16px 0;">
                You cannot change these. Expending energy here causes friction and fatigue.
            </p>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Friend's Mock Test Score</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Their preparation speed and score trajectory</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>

                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Final Exam Difficulty Level</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Paper difficulty set by exam board</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>

                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Peer Competition Pacing</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Number of aspirants or cut-off trends</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>

                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Others' Opinions & Expectations</div>
                        <div style="font-size: 11px; color: var(--text-muted);">External pressure and societal judgment</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>

                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Past Test Mistakes</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Errors already made in previous attempts</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>

                <div class="cnm-outside-row">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">Future Rank Results</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Final exam day rank outcome</div>
                    </div>
                    <span class="cnm-outside-badge">Released</span>
                </div>
            </div>
        </div>

    </div>

    <!-- 4 & 5. Lower Section: Today's Control Actions Checklist + Release Ritual Card -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-top: 20px;">
        
        <!-- Today's Control Actions Checklist -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">☑️ Today's Control Actions</h3>
                <span class="cnm-label-small cnm-badge-emerald">3/4 Done</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <label class="cnm-pz-check"><input type="checkbox" checked> <span>Complete Electrostatics Revision</span></label>
                <label class="cnm-pz-check"><input type="checkbox" checked> <span>Review Bug Tracker Error Register</span></label>
                <label class="cnm-pz-check"><input type="checkbox" checked> <span>Complete Mission Launch Protocol</span></label>
                <label class="cnm-pz-check"><input type="checkbox"> <span>Update Victory Vault Achievements</span></label>
            </div>

            <div style="margin-top: 16px; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 12px; color: var(--text-secondary);">75% Action Completion</span>
                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Adding custom control action...')">
                    + Add Action
                </button>
            </div>
        </div>

        <!-- Release Ritual Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px; border-left: 4px solid #60A5FA;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section" style="color: #60A5FA;">🕊️ The Release Ritual</h3>
                <span class="cnm-label-small" style="color: #60A5FA;">Detachment Protocol</span>
            </div>

            <div style="margin-top: 12px;">
                <label class="cnm-label-small" style="color: var(--text-primary);">"What are you holding onto that you cannot control?"</label>
                <textarea class="cnm-input" style="height: 80px; resize: none; margin-top: 6px; padding: 12px; font-size: 12.5px; background: rgba(0,0,0,0.3);" placeholder="Write down any anxiety, comparison, or external stressor you choose to release today..."></textarea>
            </div>

            <div style="margin-top: 14px;">
                <button class="cnm-btn cnm-btn--primary" style="width: 100%; justify-content: center; height: 40px; font-weight: 800; background: #60A5FA; border-color: #60A5FA; color: #000;" onclick="alert('Item consciously moved to Release Zone!')">
                    🕊️ Move to Release Zone
                </button>
            </div>
        </div>

    </div>

    <!-- 6. Future-Ready AI Control Insights Slot -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; align-items: flex-start; gap: 14px;">
            <div style="font-size: 26px;">🤖</div>
            <div>
                <span class="cnm-label-small cnm-badge-gold">FUTURE READY • AI STOIC ENGINE</span>
                <h4 style="margin: 4px 0 6px 0; font-size: 16px; font-weight: 800; color: var(--text-primary);">AI Control Suggestions & Emotional Trigger Detection</h4>
                <p style="margin: 0; font-size: 13px; color: var(--text-secondary); line-height: 1.5;">
                    AI Coach automatically analyzes your telemetry patterns to flag anxiety triggers caused by external factors and suggests direct internal locus actions.
                </p>
            </div>
        </div>
    </div>

    <!-- 7. Footer Motivational Banner -->
    <div class="cnm-card cnm-glass-card cnm-pz-footer-banner" style="margin-top: 20px;">
        <div style="font-size: 16px; font-weight: 800; color: #FFFFFF; letter-spacing: 0.3px;">
            "The moment you focus on what you can control, you become powerful again."
        </div>
        <div style="font-size: 12px; color: var(--primary-gold); margin-top: 4px; font-weight: 700;">
            — CNM Power Zone Mindset Protocol
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REWIRE -> Power Zone Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-power-zone-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-pz-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 22px 26px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
    margin-bottom: 20px;
}

.cnm-pz-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-pz-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-pz-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-pz-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-pz-chip {
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    padding: 8px 14px;
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 100px;
    text-align: center;
}

.cnm-pz-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-pz-chip-val {
    font-size: 13px;
    font-weight: 800;
}

.cnm-pz-main-grid {
    display: grid;
    grid-template-columns: 1fr 40px 1fr;
    gap: 16px;
    align-items: stretch;
}

.cnm-inside-control-card {
    padding: 24px;
    border-left: 4px solid var(--primary-emerald);
    background: rgba(16, 185, 129, 0.03);
}

.cnm-control-row {
    padding: 12px 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid rgba(16, 185, 129, 0.2);
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.2s ease;
}

.cnm-control-row:hover {
    background: rgba(16, 185, 129, 0.06);
    transform: translateX(3px);
}

.cnm-outside-control-card {
    padding: 24px;
    border-left: 4px solid rgba(255,255,255,0.2);
    background: rgba(255,255,255,0.01);
}

.cnm-outside-row {
    padding: 12px 14px;
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    opacity: 0.75;
}

.cnm-outside-badge {
    padding: 3px 10px;
    border-radius: 12px;
    font-size: 10.5px;
    font-weight: 700;
    background: rgba(255,255,255,0.04);
    color: var(--text-muted);
    border: 1px solid var(--border-color);
}

.cnm-pz-divider-col {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.cnm-pz-divider-line {
    flex: 1;
    width: 2px;
    background: linear-gradient(180deg, rgba(16,185,129,0.3) 0%, rgba(255,255,255,0.1) 100%);
}

.cnm-pz-divider-badge {
    font-size: 10px;
    font-weight: 800;
    color: var(--text-muted);
    padding: 6px 4px;
    writing-mode: vertical-lr;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.cnm-pz-check {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    color: var(--text-primary);
    padding: 8px 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
}

.cnm-pz-check input {
    accent-color: var(--primary-emerald);
    width: 16px;
    height: 16px;
}

.cnm-pz-footer-banner {
    padding: 24px 28px;
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.15) 0%, rgba(245, 158, 11, 0.1) 100%);
    border: 1px solid rgba(16, 185, 129, 0.3);
    text-align: center;
}

@media (max-width: 992px) {
    .cnm-pz-main-grid {
        grid-template-columns: 1fr;
    }
    .cnm-pz-divider-col {
        display: none;
    }
}
</style>
