<?php
/**
 * Component: REFOCUS -> Focus Block Launcher UI Presentation Template
 * 
 * Deep Work Focus Block Launcher with circular countdown timer centerpiece,
 * 4 duration cards, left & right guidance columns, pre-block checklist,
 * today's focus mission, upcoming focus blocks, and bottom statistics bar.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;
?>
<div class="cnm-focus-launcher-wrapper" id="refocusFocusLauncherWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-focus-header-bar">
        <div class="cnm-focus-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-focus-icon-badge">⚡</div>
                <div>
                    <h2 class="cnm-focus-main-title">Focus Block Launcher</h2>
                    <p class="cnm-focus-sub-title">Deep Work. Zero Distractions. Maximum Output.</p>
                </div>
            </div>
        </div>

        <div class="cnm-focus-header-telemetry">
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Study Streak</span>
                <span class="cnm-focus-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) $dto->streakCount; ?> Days</span>
            </div>
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Rank Score Tier</span>
                <span class="cnm-focus-chip-val" style="color: var(--primary-emerald);">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Aspirant Profile</span>
                <span class="cnm-focus-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Focus Duration Cards (4 Cards Grid) -->
    <div class="cnm-focus-duration-grid">
        <!-- 60 Mins -->
        <div class="cnm-duration-card" onclick="selectDuration(60, this)">
            <div class="cnm-duration-icon">⚡</div>
            <div class="cnm-duration-time">60 Mins</div>
            <div class="cnm-duration-sub">Standard Focus Block</div>
        </div>

        <!-- 90 Mins (Default Active) -->
        <div class="cnm-duration-card active" onclick="selectDuration(90, this)">
            <div class="cnm-duration-icon">🔥</div>
            <div class="cnm-duration-time">90 Mins</div>
            <div class="cnm-duration-sub">Deep Work Sweet Spot</div>
        </div>

        <!-- 120 Mins -->
        <div class="cnm-duration-card" onclick="selectDuration(120, this)">
            <div class="cnm-duration-icon">🚀</div>
            <div class="cnm-duration-time">120 Mins</div>
            <div class="cnm-duration-sub">Marathon Endurance</div>
        </div>

        <!-- Custom -->
        <div class="cnm-duration-card" onclick="selectDuration('custom', this)">
            <div class="cnm-duration-icon">⚙️</div>
            <div class="cnm-duration-time">Custom</div>
            <div class="cnm-duration-sub">Set Custom Duration</div>
        </div>
    </div>

    <!-- 3. Pro Tip Strip -->
    <div class="cnm-card cnm-glass-card cnm-protip-strip">
        <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--text-primary);">
            <span style="font-size: 16px;">💡</span>
            <span><strong>Pro Tip:</strong> 90 minutes is the optimal neuro-cognitive sweet spot for sustained deep work, memory consolidation, and peak JEE/NEET retention.</span>
        </div>
    </div>

    <!-- 3-Column Centerpiece Layout (Left Guidance | Main Launcher | Right Guidance) -->
    <div class="cnm-focus-main-grid">

        <!-- 5. LEFT GUIDANCE COLUMN -->
        <div class="cnm-guidance-col">
            <div class="cnm-card cnm-glass-card" style="height: 100%; padding: 22px; display: flex; flex-direction: column; gap: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">🎯 Focus Protocol</h3>
                    <span class="cnm-label-small cnm-badge-purple">Pre-Session</span>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">🎯</div>
                    <div>
                        <h4 class="cnm-guidance-title">Eliminate Distractions</h4>
                        <p class="cnm-guidance-desc">Mute phone notifications, close extra browser tabs, and isolate your study zone.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">🎧</div>
                    <div>
                        <h4 class="cnm-guidance-title">Enter Focus State</h4>
                        <p class="cnm-guidance-desc">Put on noise-cancelling headphones and initiate focus audio or quiet environment.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">🧠</div>
                    <div>
                        <h4 class="cnm-guidance-title">Prepare Deep Work</h4>
                        <p class="cnm-guidance-desc">Load your high-priority subject topic problems before starting the clock.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. MAIN FOCUS LAUNCHER CENTERPIECE -->
        <div class="cnm-focus-centerpiece">
            <div class="cnm-card cnm-glass-card cnm-centerpiece-card">
                
                <!-- Circular Countdown Ring -->
                <div class="cnm-timer-ring-container">
                    <svg class="cnm-timer-ring-svg" width="240" height="240">
                        <circle class="cnm-timer-ring-bg" stroke="rgba(255, 255, 255, 0.06)" stroke-width="12" fill="transparent" r="105" cx="120" cy="120" />
                        <circle class="cnm-timer-ring-progress" stroke="url(#goldGrad)" stroke-width="12" fill="transparent" r="105" cx="120" cy="120" stroke-dasharray="660" stroke-dashoffset="60" stroke-linecap="round" />
                        <defs>
                            <linearGradient id="goldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--primary-gold)" />
                                <stop offset="100%" stop-color="#F59E0B" />
                            </linearGradient>
                        </defs>
                    </svg>
                    <div class="cnm-timer-display-inner">
                        <div class="cnm-timer-digits" id="timerDigits">90:00</div>
                        <div class="cnm-timer-sublabel">Deep Work Session</div>
                    </div>
                </div>

                <!-- Action CTAs -->
                <div class="cnm-focus-cta-group">
                    <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-btn cnm-btn--primary cnm-btn--large cnm-start-btn">
                        ▶ Start Focus Block
                    </a>
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Customize block duration: Feature ready.')">
                        ⚙️ Customize Block
                    </button>
                </div>

            </div>
        </div>

        <!-- 6. RIGHT GUIDANCE COLUMN -->
        <div class="cnm-guidance-col">
            <div class="cnm-card cnm-glass-card" style="height: 100%; padding: 22px; display: flex; flex-direction: column; gap: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">⚡ Session Rewards</h3>
                    <span class="cnm-label-small cnm-badge-gold">Output</span>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(245, 158, 11, 0.15); border-color: rgba(245, 158, 11, 0.3);">⚡</div>
                    <div>
                        <h4 class="cnm-guidance-title">Deep Work Activated</h4>
                        <p class="cnm-guidance-desc">Earn +350 Rank XP upon successful completion of a 90-minute focus session.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(16, 185, 129, 0.15); border-color: rgba(16, 185, 129, 0.3);">📈</div>
                    <div>
                        <h4 class="cnm-guidance-title">Rank Score Upgrade</h4>
                        <p class="cnm-guidance-desc">Elevate your cognitive readiness score by locking in quality focus hours.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(139, 92, 246, 0.15); border-color: rgba(139, 92, 246, 0.3);">🏆</div>
                    <div>
                        <h4 class="cnm-guidance-title">Focus XP Baseline</h4>
                        <p class="cnm-guidance-desc">Baseline +150 XP awarded immediately upon launching your session.</p>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 2-Column Grid: Today's Focus Mission & Pre-Block Checklist -->
    <div class="cnm-focus-grid-2col" style="margin-top: 20px;">
        
        <!-- 7. Today's Focus Mission -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🎯 Today's Target Focus Mission</h3>
                <span class="cnm-label-small cnm-badge-gold">High Gravity Topic</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 16px; font-weight: 800; color: var(--text-primary);">
                        <?php echo !empty($dto->weaknesses) ? esc_html($dto->weaknesses[0]['topic_name']) : 'Diagnostic Baseline Focus Session'; ?>
                    </span>
                    <span class="cnm-badge-purple" style="font-size: 11px; padding: 4px 10px; border-radius: 4px;">Priority Mission</span>
                </div>

                <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.5; margin: 0;">
                    Target this high-gravity weakness node with a 90-minute deep work session to maximize readiness score improvement.
                </p>

                <div style="display: flex; gap: 16px; margin-top: 6px; font-size: 12px;">
                    <div><span style="color: var(--text-muted);">Est. Duration:</span> <strong style="color: var(--text-primary);">90 Mins</strong></div>
                    <div><span style="color: var(--text-muted);">XP Reward:</span> <strong style="color: var(--primary-gold);">+350 XP</strong></div>
                    <div><span style="color: var(--text-muted);">Target Exam:</span> <strong style="color: var(--primary-emerald);"><?php echo esc_html($targetExam); ?></strong></div>
                </div>
            </div>
        </div>

        <!-- 8. Pre-Block Checklist -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">☑️ Pre-Block Readiness Checklist</h3>
                <span class="cnm-label-small" style="color: var(--primary-emerald);">5 Requirements</span>
            </div>

            <div class="cnm-checklist-grid" style="margin-top: 14px;">
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Phone away & out of reach</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Water & study supplies nearby</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Notebook & pen ready</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>All notifications muted</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Ready for 90-minute focus</span></label>
            </div>

            <div style="margin-top: 16px;">
                <button class="cnm-btn cnm-btn--primary" style="width: 100%; justify-content: center; height: 42px; font-weight: 800;" onclick="alert('Pre-block checklist verified. Launching focus session!')">
                    I'm Ready to Focus
                </button>
            </div>
        </div>

    </div>

    <!-- 9. Upcoming Focus Blocks Timeline -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">📅 Today's Scheduled Focus Blocks</h3>
            <span class="cnm-label-small cnm-badge-gold">Execution Schedule</span>
        </div>

        <div style="margin-top: 14px;">
            <?php if (empty($dto->dailyMissions)): ?>
            <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Upcoming Focus Blocks Scheduled</p>
                <p style="margin: 4px 0 0 0; font-size: 11.5px;">Add focus blocks via Weekly Power Planner to populate your schedule.</p>
            </div>
            <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($dto->dailyMissions as $idx => $m): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <span class="cnm-label-small cnm-badge-purple" style="font-size: 10px;">Block #<?php echo $idx + 1; ?></span>
                        <div>
                            <div style="font-size: 13.5px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($m['mission_title'] ?? ''); ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);"><?php echo esc_html($m['description'] ?? ''); ?></div>
                        </div>
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: var(--primary-gold);">90 Mins</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 10. Bottom Statistics Bar (3 Premium Cards) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 20px;">
        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Best Daily Focus Average</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">
                <?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs/day' : 'No Data Yet'; ?>
            </div>
            <span style="font-size: 11px; color: var(--text-muted);"><?php echo $weeklyActiveHrs > 0 ? "{$weeklyActiveHrs} total weekly focus hrs" : 'No focus history recorded'; ?></span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Today's Focus Target</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">
                90 Minutes
            </div>
            <span style="font-size: 11px; color: var(--text-muted);">Recommended deep work block</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Today's Active Focus Time</span>
            <div style="font-size: 24px; font-weight: 800; color: #A78BFA; margin-top: 4px;">
                <?php echo ($dto->weeklyActiveMinutes ?? 0) > 0 ? $dto->weeklyActiveMinutes . ' Mins' : 'No Data Yet'; ?>
            </div>
            <span style="font-size: 11px; color: var(--text-muted);">Recorded focus session time</span>
        </div>
    </div>

</div>

<script>
function selectDuration(mins, el) {
    document.querySelectorAll('.cnm-duration-card').forEach(card => card.classList.remove('active'));
    el.classList.add('active');
    const digits = document.getElementById('timerDigits');
    if (digits) {
        if (mins === 'custom') {
            digits.innerText = '45:00';
        } else {
            digits.innerText = mins + ':00';
        }
    }
}
</script>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Focus Block Launcher UI Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-focus-launcher-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-focus-header-bar {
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

.cnm-focus-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-focus-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-focus-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-focus-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-focus-chip {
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

.cnm-focus-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-focus-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 2. Focus Duration Cards Grid */
.cnm-focus-duration-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 16px;
}

.cnm-duration-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 18px 20px;
    backdrop-filter: blur(10px);
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 6px;
}

.cnm-duration-card:hover {
    border-color: rgba(245, 158, 11, 0.5);
    transform: translateY(-2px);
}

.cnm-duration-card.active {
    border: 2px solid var(--primary-gold);
    background: rgba(245, 158, 11, 0.08);
    box-shadow: 0 0 20px rgba(245, 158, 11, 0.2);
}

.cnm-duration-icon {
    font-size: 24px;
}

.cnm-duration-time {
    font-size: 18px;
    font-weight: 800;
    color: var(--text-primary);
}

.cnm-duration-sub {
    font-size: 11.5px;
    color: var(--text-secondary);
}

.cnm-protip-strip {
    padding: 12px 18px;
    margin-bottom: 20px;
    border-left: 3px solid var(--primary-gold);
}

/* 3-Column Centerpiece Layout */
.cnm-focus-main-grid {
    display: grid;
    grid-template-columns: 280px 1fr 280px;
    gap: 20px;
}

.cnm-guidance-col {
    display: flex;
    flex-direction: column;
}

.cnm-guidance-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.cnm-guidance-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: rgba(255,255,255,0.04);
    border: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.cnm-guidance-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
}

.cnm-guidance-desc {
    font-size: 11.5px;
    color: var(--text-secondary);
    margin: 2px 0 0 0;
    line-height: 1.4;
}

/* Centerpiece Card */
.cnm-centerpiece-card {
    padding: 36px 24px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    height: 100%;
    box-shadow: 0 12px 36px rgba(0,0,0,0.4);
}

.cnm-timer-ring-container {
    position: relative;
    width: 240px;
    height: 240px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 24px;
}

.cnm-timer-ring-svg {
    transform: rotate(-90deg);
}

.cnm-timer-display-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-timer-digits {
    font-size: 46px;
    font-weight: 800;
    color: var(--text-primary);
    letter-spacing: 1px;
    line-height: 1;
}

.cnm-timer-sublabel {
    font-size: 12px;
    font-weight: 600;
    color: var(--primary-gold);
    margin-top: 6px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.cnm-focus-cta-group {
    display: flex;
    flex-direction: column;
    gap: 12px;
    width: 100%;
    max-width: 260px;
}

.cnm-start-btn {
    width: 100%;
    justify-content: center;
    height: 48px;
    font-size: 15px;
    font-weight: 800;
    box-shadow: 0 4px 20px rgba(245, 158, 11, 0.3);
}

.cnm-focus-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-checklist-grid {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.cnm-checklist-item {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    color: var(--text-primary);
    cursor: pointer;
    padding: 8px 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 6px;
}
.cnm-checklist-item input {
    accent-color: var(--primary-emerald);
    width: 16px;
    height: 16px;
}

@media (max-width: 1100px) {
    .cnm-focus-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>
