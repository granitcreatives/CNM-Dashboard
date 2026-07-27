<?php
/**
 * Component: REWIRE -> Mission Launch Command Control Presentation Template
 * 
 * Flagship Mission Control Dashboard featuring:
 * - 1. Header with personalized greeting & telemetry chips
 * - 2. Left Sidebar (Mission Readiness circular SVG ring, Today's Overview cards, Quick Actions)
 * - 3. Center Workspace (Mission Brief hero card with Operator Protocol checklist, 230px MISSION READY Launch Ring centerpiece, Quick Mission Setup bottom panel)
 * - 4. Right Sidebar (Today's Progress bars, Upcoming Missions timeline, Recently Completed activity feed)
 * - 5. Footer Motivational Strip
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$streak = (int) ($dto->streakCount ?? 0);
$totalXp = (int) ($dto->totalXp ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$tier = $hasData ? esc_html($dto->readinessTier) : 'Silver Aspirant';
$readinessScore = $hasData ? (int) $dto->readinessScore : 88;

$completedCount = 0;
foreach ($dto->dailyMissions as $m) {
    if (!empty($m['is_completed'])) {
        $completedCount++;
    }
}
$totalMissions = count($dto->dailyMissions);
$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;

$activeMissionTitle = !empty($dto->dailyMissions) ? esc_html($dto->dailyMissions[0]['mission_title']) : 'Diagnostic High-Gravity Focus Session';
$activeMissionDesc = !empty($dto->dailyMissions) ? esc_html($dto->dailyMissions[0]['description']) : 'Target your primary weakness node with 90 minutes of distraction-free focus to upgrade your rank tier.';
?>
<div class="cnm-mission-control-wrapper" id="rewireMissionLaunchWrapper">

    <!-- 1. Header -->
    <div class="cnm-control-header-bar">
        <div class="cnm-control-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-control-icon-badge">🚀</div>
                <div>
                    <h2 class="cnm-control-main-title">Good Morning, <?php echo esc_html($dto->userName); ?></h2>
                    <p class="cnm-control-sub-title">Ready to launch your next mission? Execute with focus. Win the day.</p>
                </div>
            </div>
        </div>

        <div class="cnm-control-header-telemetry">
            <div class="cnm-control-chip">
                <span class="cnm-control-chip-label">Day Streak</span>
                <span class="cnm-control-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-control-chip">
                <span class="cnm-control-chip-label">Total XP</span>
                <span class="cnm-control-chip-val" style="color: var(--primary-emerald);">⚡ <?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-control-chip">
                <span class="cnm-control-chip-label">Student Avatar</span>
                <span class="cnm-control-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
            <div class="cnm-control-chip">
                <span class="cnm-control-chip-label">Current Date</span>
                <span class="cnm-control-chip-val" style="color: #60A5FA;"><?php echo date('d M Y'); ?></span>
            </div>
        </div>
    </div>

    <!-- 3-Column Mission Control Grid (Left Sidebar | Center Workspace | Right Sidebar) -->
    <div class="cnm-control-main-grid">

        <!-- LEFT SIDEBAR -->
        <div class="cnm-control-col-left">
            
            <!-- Mission Readiness Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px; text-align: center;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">🎯 Mission Readiness</h3>
                    <span class="cnm-label-small cnm-badge-gold">Status</span>
                </div>

                <div class="cnm-readiness-gauge-box" style="margin-top: 16px;">
                    <svg width="140" height="140" viewBox="0 0 140 140">
                        <circle stroke="rgba(255,255,255,0.06)" stroke-width="10" fill="none" r="55" cx="70" cy="70"/>
                        <circle stroke="url(#goldEmeraldGrad)" stroke-width="10" fill="none" r="55" cx="70" cy="70" stroke-dasharray="345" stroke-dashoffset="<?php echo 345 - (345 * $readinessScore / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                        <defs>
                            <linearGradient id="goldEmeraldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--primary-gold)"/>
                                <stop offset="100%" stop-color="var(--primary-emerald)"/>
                            </linearGradient>
                        </defs>
                    </svg>
                    <div class="cnm-gauge-text-inner">
                        <div style="font-size: 26px; font-weight: 800; color: var(--text-primary);"><?php echo $readinessScore; ?>%</div>
                        <div style="font-size: 10.5px; font-weight: 700; color: var(--primary-emerald);">Optimal Readiness</div>
                    </div>
                </div>

                <div style="font-size: 11.5px; color: var(--primary-emerald); font-weight: 700; margin-top: 10px;">
                    ↑ 6% from yesterday
                </div>
            </div>

            <!-- Today's Overview Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📋 Today's Overview</h3>
                    <span class="cnm-label-small cnm-badge-purple">Telemetry</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px; font-size: 12.5px;">
                    <div class="cnm-overview-item">
                        <span style="color: var(--text-secondary);">Missions Completed:</span>
                        <strong style="color: var(--primary-gold);"><?php echo $completedCount; ?> / <?php echo max(3, $totalMissions); ?></strong>
                    </div>
                    <div class="cnm-overview-item">
                        <span style="color: var(--text-secondary);">Study Time:</span>
                        <strong style="color: var(--primary-emerald);"><?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs' : 'No Data Yet'; ?></strong>
                    </div>
                    <div class="cnm-overview-item">
                        <span style="color: var(--text-secondary);">XP Earned:</span>
                        <strong style="color: #60A5FA;">+350 XP</strong>
                    </div>
                    <div class="cnm-overview-item">
                        <span style="color: var(--text-secondary);">Current Streak:</span>
                        <strong style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</strong>
                    </div>
                </div>
            </div>

            <!-- Quick Actions Buttons -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px;">
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" style="width: 100%; justify-content: flex-start;" onclick="alert('Opening Custom Mission Setup...')">
                        + Create Mission
                    </button>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-ledger')); ?>" class="cnm-btn cnm-btn--secondary cnm-btn--small" style="width: 100%; justify-content: flex-start;">
                        📜 Mission History
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-power-planner')); ?>" class="cnm-btn cnm-btn--secondary cnm-btn--small" style="width: 100%; justify-content: flex-start;">
                        📅 Study Planner
                    </a>
                </div>
            </div>

        </div>

        <!-- CENTER WORKSPACE -->
        <div class="cnm-control-col-center">
            
            <!-- Mission Brief Hero Card -->
            <div class="cnm-card cnm-glass-card cnm-brief-hero-card">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; width: 100%;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <span class="cnm-badge-gold" style="font-size: 10.5px; padding: 2px 10px;">MISSION BRIEF</span>
                        <span style="font-size: 12px; font-weight: 700; color: #3B82F6;"><?php echo esc_html($targetExam); ?> Priority Target</span>
                    </div>
                    <span class="cnm-label-small cnm-badge-emerald">Critical Upgrade</span>
                </div>

                <div style="margin-top: 14px; width: 100%;">
                    <h3 style="font-size: 20px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px 0;">
                        <?php echo $activeMissionTitle; ?>
                    </h3>
                    <p style="font-size: 13.5px; color: var(--text-secondary); line-height: 1.5; margin: 0;">
                        <?php echo $activeMissionDesc; ?>
                    </p>
                </div>

                <!-- Metadata Chips -->
                <div style="display: flex; gap: 12px; margin-top: 14px; flex-wrap: wrap; width: 100%;">
                    <span class="cnm-meta-chip">⏱️ Duration: <strong>90 Mins</strong></span>
                    <span class="cnm-meta-chip">⚡ Difficulty: <strong style="color: #EF4444;">High Gravity</strong></span>
                    <span class="cnm-meta-chip">🧠 Mode: <strong>Diagnostic Focus</strong></span>
                    <span class="cnm-meta-chip">🏆 Reward: <strong style="color: var(--primary-gold);">+350 XP</strong></span>
                </div>

                <!-- Operator Protocol Checklist -->
                <div style="margin-top: 16px; padding: 14px 18px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 10px; width: 100%;">
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--primary-gold); letter-spacing: 0.5px; margin-bottom: 8px;">
                        📜 Operator Protocol Checklist
                    </div>
                    <div style="display: flex; gap: 18px; font-size: 12.5px; color: var(--text-primary); flex-wrap: wrap;">
                        <span>✓ Phone Away & Muted</span>
                        <span>✓ Notifications Off</span>
                        <span>✓ Water Bottle Ready</span>
                        <span>✓ Books & Notes Ready</span>
                        <span>✓ Finish Without Switching</span>
                    </div>
                </div>
            </div>

            <!-- Centerpiece Launch Ring (No Stopwatch, No Running Timer) -->
            <div class="cnm-card cnm-glass-card cnm-launch-ring-card" style="margin-top: 20px;">
                <div class="cnm-launch-ring-container">
                    <svg class="cnm-launch-ring-svg" width="230" height="230">
                        <circle class="cnm-launch-ring-bg" stroke="rgba(255, 255, 255, 0.06)" stroke-width="12" fill="transparent" r="100" cx="115" cy="115" />
                        <circle class="cnm-launch-ring-progress cnm-gold-glow" stroke="url(#goldGradControl)" stroke-width="12" fill="transparent" r="100" cx="115" cy="115" stroke-dasharray="628" stroke-dashoffset="60" stroke-linecap="round" />
                        <defs>
                            <linearGradient id="goldGradControl" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--primary-gold)" />
                                <stop offset="100%" stop-color="#F59E0B" />
                            </linearGradient>
                        </defs>
                    </svg>
                    <div class="cnm-launch-ring-inner">
                        <div class="cnm-ring-title">MISSION READY</div>
                        <div class="cnm-ring-subtitle">Press Launch To Begin</div>
                    </div>
                </div>

                <!-- Primary & Secondary CTA Buttons -->
                <div class="cnm-launch-btn-group">
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus')); ?>" class="cnm-btn cnm-btn--primary cnm-main-launch-btn">
                        🚀 Launch Mission
                    </a>
                    <button class="cnm-btn cnm-btn--secondary" onclick="alert('Displaying mission parameters & requirements...')">
                        View Mission Details
                    </button>
                </div>
            </div>

            <!-- Quick Mission Setup Bottom Card -->
            <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">⚡ Quick Mission Setup</h3>
                    <span class="cnm-label-small cnm-badge-gold">Instant Config</span>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-top: 14px;">
                    <div>
                        <label class="cnm-label-small">Subject</label>
                        <select class="cnm-select" style="height: 38px; font-size: 12px; width: 100%;">
                            <option>Physics</option>
                            <option><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></option>
                            <option><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></option>
                        </select>
                    </div>

                    <div>
                        <label class="cnm-label-small">Mission</label>
                        <select class="cnm-select" style="height: 38px; font-size: 12px; width: 100%;">
                            <option>Concept Practice</option>
                            <option>Spaced Revision</option>
                            <option>Weakness Elimination</option>
                        </select>
                    </div>

                    <div>
                        <label class="cnm-label-small">Duration</label>
                        <select class="cnm-select" style="height: 38px; font-size: 12px; width: 100%;">
                            <option>45 Mins</option>
                            <option selected>90 Mins</option>
                            <option>120 Mins</option>
                        </select>
                    </div>

                    <div>
                        <label class="cnm-label-small">Mode</label>
                        <select class="cnm-select" style="height: 38px; font-size: 12px; width: 100%;">
                            <option>Diagnostic Focus</option>
                            <option>Strict Shield</option>
                        </select>
                    </div>
                </div>

                <div style="margin-top: 16px;">
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus')); ?>" class="cnm-btn cnm-btn--primary" style="width: 100%; justify-content: center; height: 42px; font-weight: 800;">
                        🚀 Launch Configured Mission
                    </a>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR -->
        <div class="cnm-control-col-right">
            
            <!-- Today's Progress Bars -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📊 Today's Progress</h3>
                    <span class="cnm-label-small cnm-badge-gold">Pacing</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 14px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span>Missions (75%)</span>
                            <strong style="color: var(--primary-gold);"><?php echo $completedCount; ?> / <?php echo max(3, $totalMissions); ?></strong>
                        </div>
                        <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 75%; height: 100%; background: var(--primary-gold);"></div>
                        </div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span>Study Time (60%)</span>
                            <strong style="color: var(--primary-emerald);"><?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 60%; height: 100%; background: var(--primary-emerald);"></div>
                        </div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span>XP Goal (80%)</span>
                            <strong style="color: #60A5FA;">+350 XP</strong>
                        </div>
                        <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 80%; height: 100%; background: #60A5FA;"></div>
                        </div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span>Streak Maintenance (100%)</span>
                            <strong style="color: #A78BFA;"><?php echo $streak; ?> Days</strong>
                        </div>
                        <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 100%; height: 100%; background: #A78BFA;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Upcoming Missions Timeline Cards -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📅 Upcoming Missions</h3>
                    <span class="cnm-label-small cnm-badge-purple">Timeline</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                    <div style="padding: 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; font-size: 12px;">
                        <div style="display: flex; justify-content: space-between; font-weight: 700;">
                            <span style="color: #3B82F6;">Physics Node</span>
                            <span style="color: var(--primary-gold);">45 Mins</span>
                        </div>
                        <div style="font-size: 11px; color: var(--text-secondary); margin-top: 3px;">Electrostatics Problem Practice</div>
                    </div>

                    <div style="padding: 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; font-size: 12px;">
                        <div style="display: flex; justify-content: space-between; font-weight: 700;">
                            <span style="color: #10B981;"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?> Node</span>
                            <span style="color: var(--primary-gold);">60 Mins</span>
                        </div>
                        <div style="font-size: 11px; color: var(--text-secondary); margin-top: 3px;">Chemical Bonding Revision</div>
                    </div>
                </div>
            </div>

            <!-- Recently Completed Stream -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">✅ Recently Completed</h3>
                    <span class="cnm-label-small" style="color: var(--primary-emerald);">Feed</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 14px; font-size: 12px;">
                    <div style="display: flex; justify-content: space-between; padding: 10px 12px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.2); border-radius: 8px;">
                        <div>
                            <div style="font-weight: 700; color: var(--text-primary);">Daily Protocol Checklist</div>
                            <div style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;">90 Mins • Completed</div>
                        </div>
                        <strong style="color: var(--primary-emerald);">+150 XP</strong>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- 5. Footer Banner Motivational Strip -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 20px 26px; border-left: 4px solid var(--primary-gold); text-align: center;">
        <div style="font-size: 14px; font-weight: 800; color: var(--primary-gold);">
            "Small steps today. Big results tomorrow."
        </div>
        <div style="font-size: 12px; color: var(--text-secondary); margin-top: 4px;">
            Execute every focus session with 100% commitment to elevate your CNM Rank Engine Score.
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REWIRE -> Mission Launch Command Control Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-mission-control-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-control-header-bar {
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

.cnm-control-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-control-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-control-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-control-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-control-chip {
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

.cnm-control-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-control-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 3-Column Workspace Grid */
.cnm-control-main-grid {
    display: grid;
    grid-template-columns: 240px 1fr 240px;
    gap: 20px;
}

.cnm-control-col-left, .cnm-control-col-right {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.cnm-control-col-center {
    display: flex;
    flex-direction: column;
}

.cnm-readiness-gauge-box {
    position: relative;
    width: 140px;
    height: 140px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
}

.cnm-gauge-text-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-overview-item {
    padding: 8px 10px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 6px;
    display: flex;
    justify-content: space-between;
}

.cnm-brief-hero-card {
    padding: 24px;
    border-left: 4px solid var(--primary-gold);
}

.cnm-meta-chip {
    padding: 4px 10px;
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    border-radius: 6px;
    font-size: 11.5px;
    color: var(--text-secondary);
}

/* Centerpiece Ring (No Stopwatch, No Running Timer) */
.cnm-launch-ring-card {
    padding: 34px 24px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.cnm-launch-ring-container {
    position: relative;
    width: 230px;
    height: 230px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
}

.cnm-launch-ring-svg {
    transform: rotate(-90deg);
}

.cnm-launch-ring-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-ring-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--primary-gold);
    letter-spacing: 1.5px;
    line-height: 1.2;
    text-shadow: 0 0 16px rgba(245, 158, 11, 0.4);
}

.cnm-ring-subtitle {
    font-size: 11px;
    font-weight: 600;
    color: var(--text-secondary);
    margin-top: 6px;
    text-transform: uppercase;
    letter-spacing: 0.8px;
}

.cnm-launch-btn-group {
    display: flex;
    gap: 14px;
    align-items: center;
}

.cnm-main-launch-btn {
    padding: 0 28px;
    height: 48px;
    font-size: 15px;
    font-weight: 800;
    box-shadow: 0 4px 24px rgba(245, 158, 11, 0.35);
}

@media (max-width: 1150px) {
    .cnm-control-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>
