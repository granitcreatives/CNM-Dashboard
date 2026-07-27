<?php
/**
 * Component: REFOCUS -> Daily Missions Command Center UI Presentation Template
 * 
 * Premium Mission Command Center featuring:
 * - 1. Hero Header & Telemetry Chips
 * - 2. Today's Goal Hero Card
 * - 3. Today's Missions Stacked Cards (Centerpiece)
 * - 4. Daily Checklist & Circular Progress Ring
 * - 5. Right Sidebar (Focus Block Timer, Study Hours Gauge, Subject Plan, Motivational Quote)
 * - 6. Bottom Row (Recovery Chapter, Yesterday Review, Tomorrow Preview)
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$completedCount = 0;
foreach ($dto->dailyMissions as $m) {
    if (!empty($m['is_completed'])) {
        $completedCount++;
    }
}
$totalMissions = count($dto->dailyMissions);
$missionsPercent = ($totalMissions > 0) ? (int) round(($completedCount / $totalMissions) * 100) : 0;
$dashOffset = 263 - (($missionsPercent / 100) * 263);

$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;
$hasData = !empty($dto->readinessUnlocked);
?>
<div class="cnm-missions-wrapper" id="refocusMissionsWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-missions-header-bar">
        <div class="cnm-missions-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-missions-icon-badge">🎯</div>
                <div>
                    <h2 class="cnm-missions-main-title">Daily Mission Panel</h2>
                    <p class="cnm-missions-sub-title">Your daily plan. 100% Focus. Maximum Impact.</p>
                </div>
            </div>
        </div>

        <div class="cnm-missions-header-telemetry">
            <div class="cnm-missions-chip">
                <span class="cnm-missions-chip-label">Study Streak</span>
                <span class="cnm-missions-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) $dto->streakCount; ?> Days</span>
            </div>
            <div class="cnm-missions-chip">
                <span class="cnm-missions-chip-label">Rank Score Tier</span>
                <span class="cnm-missions-chip-val" style="color: var(--primary-emerald);">
                    <?php echo $hasData ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
            <div class="cnm-missions-chip">
                <span class="cnm-missions-chip-label">Student Profile</span>
                <span class="cnm-missions-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Today's Goal Hero Card -->
    <div class="cnm-card cnm-glass-card cnm-goal-hero-card">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 20px; width: 100%;">
            <div style="display: flex; align-items: center; gap: 18px;">
                <div class="cnm-goal-icon">🎯</div>
                <div>
                    <span class="cnm-label-small cnm-badge-gold">Daily Command Objective</span>
                    <h3 style="font-size: 22px; font-weight: 800; color: var(--text-primary); margin: 2px 0 4px 0;">Today's Goal: Complete 3 Priorities</h3>
                    <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">
                        Finish your priorities, complete a Focus Block and move closer to your target rank tier.
                    </p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 20px;">
                <div style="text-align: right;">
                    <span class="cnm-label-small">Mission Progress</span>
                    <div style="font-size: 22px; font-weight: 800; color: var(--primary-gold);">
                        <?php echo $completedCount; ?> / <?php echo max(3, $totalMissions); ?> Completed
                    </div>
                </div>

                <div style="position: relative; width: 68px; height: 68px; display: flex; align-items: center; justify-content: center;">
                    <svg width="68" height="68" viewBox="0 0 68 68">
                        <circle stroke="rgba(255,255,255,0.06)" stroke-width="6" fill="none" r="28" cx="34" cy="34"/>
                        <circle stroke="var(--primary-gold)" stroke-width="6" fill="none" r="28" cx="34" cy="34" stroke-dasharray="176" stroke-dashoffset="<?php echo 176 - (176 * $missionsPercent / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                    </svg>
                    <span style="position: absolute; font-size: 12px; font-weight: 800; color: var(--primary-gold);"><?php echo $missionsPercent; ?>%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Workspace Grid (Centerpiece Stacked Missions + Right Sidebar) -->
    <div class="cnm-missions-main-grid" style="margin-top: 20px;">
        
        <!-- LEFT: Stacked Missions & Checklist -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            
            <!-- 3. Today's Missions Centerpiece -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📋 Today's High-Yield Missions</h3>
                    <span class="cnm-label-small cnm-badge-gold">Priority Queue</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 16px;">
                    <?php if (empty($dto->dailyMissions)): ?>
                    <div style="padding: 36px; text-align: center; color: var(--text-muted); font-size: 13px;">
                        <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Daily Missions Assigned</p>
                        <p style="margin: 4px 0 0 0; font-size: 11.5px;">Your daily priorities are clear for today.</p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($dto->dailyMissions as $idx => $m): 
                            $isDone = !empty($m['is_completed']);
                            $subjColors = ['#3B82F6', '#10B981', '#8B5CF6', '#F59E0B'];
                            $color = $subjColors[$idx % count($subjColors)];
                        ?>
                        <div class="cnm-mission-card <?php echo $isDone ? 'completed' : ''; ?>" style="border-left: 4px solid <?php echo $color; ?>;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;">
                                <div style="display: flex; align-items: flex-start; gap: 14px;">
                                    <div class="cnm-mission-num" style="background: <?php echo $color; ?>20; color: <?php echo $color; ?>;">
                                        #<?php echo $idx + 1; ?>
                                    </div>
                                    <div>
                                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                            <span class="cnm-badge-gold" style="font-size: 10px; padding: 2px 8px;">High Gravity</span>
                                            <span style="font-size: 11px; font-weight: 700; color: <?php echo $color; ?>;"><?php echo esc_html($targetExam); ?> Node</span>
                                        </div>
                                        <h4 class="cnm-mission-title" style="<?php echo $isDone ? 'text-decoration: line-through; color: var(--text-muted);' : ''; ?>">
                                            <?php echo esc_html($m['mission_title'] ?? ''); ?>
                                        </h4>
                                        <p class="cnm-mission-desc"><?php echo esc_html($m['description'] ?? ''); ?></p>
                                    </div>
                                </div>

                                <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 10px; flex-shrink: 0;">
                                    <div style="font-size: 12px; font-weight: 700; color: var(--primary-gold);">+150 XP</div>
                                    <button class="cnm-btn <?php echo $isDone ? 'cnm-btn--secondary' : 'cnm-btn--primary'; ?> cnm-btn--small" <?php echo $isDone ? 'disabled' : ''; ?> onclick="alert('Mission launched!')">
                                        <?php echo $isDone ? '✓ Completed' : '▶ Start Mission'; ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4. Daily Checklist & Completion Circle Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">☑️ Daily Protocol Checklist</h3>
                    <span class="cnm-label-small" style="color: var(--primary-emerald);">4 Standard Steps</span>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px; margin-top: 16px;">
                    <div class="cnm-checklist-col">
                        <label class="cnm-check-row"><input type="checkbox" checked disabled> <span>Daily Targets Planned</span></label>
                        <label class="cnm-check-row"><input type="checkbox" <?php echo $weeklyActiveHrs > 0 ? 'checked' : ''; ?> disabled> <span>Focus Block Completed</span></label>
                        <label class="cnm-check-row"><input type="checkbox" checked disabled> <span>Spaced Revision Logged</span></label>
                        <label class="cnm-check-row"><input type="checkbox" <?php echo $dto->testsCount > 0 ? 'checked' : ''; ?> disabled> <span>Diagnostic Mistakes Logged</span></label>
                    </div>

                    <div style="display: flex; flex-direction: column; align-items: center; padding: 14px 20px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px;">
                        <span class="cnm-label-small">Checklist Completion</span>
                        <div style="font-size: 26px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;"><?php echo $missionsPercent; ?>%</div>
                        <span style="font-size: 11px; color: var(--text-muted);"><?php echo $completedCount; ?> of <?php echo max(3, $totalMissions); ?> items clear</span>
                    </div>
                </div>
            </div>

        </div>

        <!-- 5. RIGHT SIDEBAR WORKSPACE -->
        <div class="cnm-missions-sidebar">
            
            <!-- Focus Block Countdown Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px; text-align: center;">
                <span class="cnm-label-small cnm-badge-gold">Focus Engine</span>
                <h4 style="margin: 8px 0 2px 0; font-size: 16px; font-weight: 800; color: var(--text-primary);">Deep Work Session</h4>
                <div style="font-size: 32px; font-weight: 800; color: var(--primary-gold); margin: 6px 0;">90:00</div>
                <a href="<?php echo esc_url(site_url('/dashboard#refocus')); ?>" class="cnm-btn cnm-btn--primary" style="width: 100%; justify-content: center; height: 40px; font-weight: 800; margin-top: 6px;">
                    ▶ Start Focus Block
                </a>
            </div>

            <!-- Today's Study Hours Gauge -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">⏱️ Today's Study Hours</h3>
                    <span class="cnm-label-small cnm-badge-purple">Telemetry</span>
                </div>

                <div style="display: flex; flex-direction: column; align-items: center; margin-top: 14px;">
                    <div style="font-size: 24px; font-weight: 800; color: var(--primary-emerald);">
                        <?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs' : 'No Data Yet'; ?>
                    </div>
                    <span style="font-size: 11.5px; color: var(--text-secondary); margin-top: 2px;">
                        <?php echo $weeklyActiveHrs > 0 ? "{$weeklyActiveHrs} total weekly focus hrs" : 'Log focus block to start tracking'; ?>
                    </span>
                </div>
            </div>

            <!-- Subject-wise Plan -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📚 Subject-wise Plan</h3>
                    <span class="cnm-label-small" style="color: #60A5FA;">Distribution</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span>Physics (Blue)</span>
                            <strong style="color: #3B82F6;">40%</strong>
                        </div>
                        <div style="height: 5px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 40%; height: 100%; background: #3B82F6;"></div>
                        </div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span><?php echo $showBio ? 'Biology' : 'Chemistry'; ?> (Green)</span>
                            <strong style="color: #10B981;">35%</strong>
                        </div>
                        <div style="height: 5px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 35%; height: 100%; background: #10B981;"></div>
                        </div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?> (Purple)</span>
                            <strong style="color: #8B5CF6;">25%</strong>
                        </div>
                        <div style="height: 5px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                            <div style="width: 25%; height: 100%; background: #8B5CF6;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Motivational Quote Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 3px solid var(--primary-gold);">
                <div style="font-size: 12px; font-style: italic; color: var(--text-primary); line-height: 1.4;">
                    "Small daily improvements over time lead to stunning rank results."
                </div>
                <div style="font-size: 10.5px; font-weight: 700; color: var(--primary-gold); margin-top: 6px;">— CNM AI Coach</div>
            </div>

        </div>

    </div>

    <!-- 6. Bottom Cards (3 Equally Sized Cards Grid) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 20px;">
        
        <!-- Recovery Chapter -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🛡️ High Priority Recovery Topic</h3>
                <span class="cnm-label-small cnm-badge-gold">Recovery Target</span>
            </div>
            <div style="margin-top: 12px;">
                <div style="font-size: 14px; font-weight: 800; color: var(--text-primary);">
                    <?php echo !empty($dto->weaknesses) ? esc_html($dto->weaknesses[0]['topic_name']) : 'Diagnostic Focus Session'; ?>
                </div>
                <div style="display: flex; justify-content: space-between; margin-top: 8px; font-size: 12px;">
                    <span style="color: var(--text-secondary);">Potential Mark Gain:</span>
                    <strong style="color: var(--primary-emerald);">+15 Marks</strong>
                </div>
            </div>
        </div>

        <!-- Yesterday Review -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⏪ Yesterday Review</h3>
                <span class="cnm-label-small cnm-badge-purple">Audit Log</span>
            </div>
            <div style="display: flex; flex-direction: column; gap: 4px; margin-top: 12px; font-size: 12px;">
                <div style="display: flex; justify-content: space-between;">
                    <span style="color: var(--text-secondary);">Missions Completed:</span>
                    <strong style="color: var(--primary-gold);">3 / 3 Completed</strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span style="color: var(--text-secondary);">Focus Time Logged:</span>
                    <strong style="color: var(--primary-emerald);">2.5 Hours</strong>
                </div>
            </div>
        </div>

        <!-- Tomorrow Preview -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⏩ Tomorrow Preview</h3>
                <span class="cnm-label-small" style="color: #06B6D4;">Next Schedule</span>
            </div>
            <div style="margin-top: 12px; display: flex; flex-direction: column; gap: 10px;">
                <div style="font-size: 12.5px; color: var(--text-secondary);">
                    3 High-gravity chapter nodes scheduled for tomorrow's execution block.
                </div>
                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" style="justify-content: center;" onclick="alert('Viewing tomorrow plan...')">
                    View Tomorrow's Plan →
                </button>
            </div>
        </div>

    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Daily Missions Command Center Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-missions-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-missions-header-bar {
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

.cnm-missions-icon-badge {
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

.cnm-missions-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-missions-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-missions-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-missions-chip {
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

.cnm-missions-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-missions-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 2. Today's Goal Hero Card */
.cnm-goal-hero-card {
    padding: 22px 26px;
    border-left: 4px solid var(--primary-gold);
}

.cnm-goal-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.15);
    border: 1px solid rgba(245, 158, 11, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    flex-shrink: 0;
}

.cnm-missions-main-grid {
    display: grid;
    grid-template-columns: 1fr 300px;
    gap: 20px;
}

.cnm-mission-card {
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 18px 20px;
    transition: all 0.2s ease;
}

.cnm-mission-card:hover {
    background: rgba(255,255,255,0.04);
    transform: translateY(-2px);
}

.cnm-mission-card.completed {
    opacity: 0.6;
}

.cnm-mission-num {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 800;
    flex-shrink: 0;
}

.cnm-mission-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0 0 4px 0;
}

.cnm-mission-desc {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 0;
    line-height: 1.4;
}

.cnm-checklist-col {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.cnm-check-row {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    color: var(--text-primary);
}
.cnm-check-row input {
    accent-color: var(--primary-emerald);
    width: 16px;
    height: 16px;
}

.cnm-missions-sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

@media (max-width: 1050px) {
    .cnm-missions-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>
