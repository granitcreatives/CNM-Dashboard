<?php
/**
 * Component: REWIRE -> Bug Tracker (Software Engineering Inspired UI Presentation Template)
 * 
 * Recreates the Bug Tracker interface inspired by Linear / Jira / GitHub Issues / Notion.
 * 
 * Features:
 * - 1. Header Bar with greeting & telemetry chips
 * - 2. Hero Header Banner (🐞 Bug Tracker + ➕ Log New Bug button)
 * - 3. 4 KPI Analytics Cards (Open Bugs, Resolved Bugs, Fix Rate, Bugs This Week)
 * - 4. Bug Categories Bar (Concept, Calculation, Time Management, Accuracy, Revision, Habit)
 * - 5. Filter & Search Toolbar
 * - 6. Main Workspace Grid: Bug Table + Selected Bug Details Drawer
 * - 7. Future-Ready AI Pattern Detection Card
 * - 8. Bottom Analytics (Most Common Bug, Most Affected Subject, Most Buggy Topic)
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$streak = (int) ($dto->streakCount ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$tier = $hasData ? esc_html($dto->readinessTier) : 'Silver Aspirant';
$readinessScore = $hasData ? (int) $dto->readinessScore : 88;

$weaknesses = !empty($dto->weaknesses) ? $dto->weaknesses : [];
$openCount = count($weaknesses);
?>
<div class="cnm-bug-tracker-wrapper" id="rewireBugTrackerWrapper">

    <!-- 1. Header Bar -->
    <div class="cnm-bugs-header-bar">
        <div class="cnm-bugs-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-bugs-icon-badge">🐞</div>
                <div>
                    <h2 class="cnm-bugs-main-title">Welcome back, <?php echo esc_html($dto->userName); ?> 👋</h2>
                    <p class="cnm-bugs-sub-title">Mistakes are data. Use them. Fix them. Master the exam.</p>
                </div>
            </div>
        </div>

        <div class="cnm-bugs-header-telemetry">
            <div class="cnm-bugs-chip">
                <span class="cnm-bugs-chip-label">Day Streak</span>
                <span class="cnm-bugs-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-bugs-chip">
                <span class="cnm-bugs-chip-label">Rank Score</span>
                <span class="cnm-bugs-chip-val" style="color: var(--primary-emerald);"><?php echo $readinessScore; ?>%</span>
            </div>
            <div class="cnm-bugs-chip">
                <span class="cnm-bugs-chip-label">Student Avatar</span>
                <span class="cnm-bugs-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Hero Banner Card -->
    <div class="cnm-card cnm-glass-card cnm-bugs-hero-card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; width: 100%;">
            <div>
                <span class="cnm-badge-gold" style="font-size: 10.5px; padding: 2px 10px;">SOFTWARE ISSUE ENGINE</span>
                <h3 style="font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 4px 0 2px 0;">🐞 Bug Tracker</h3>
                <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">
                    Track every mistake. Fix the root cause. Prevent it from happening again.
                </p>
            </div>

            <button class="cnm-btn cnm-btn--primary" style="height: 44px; font-weight: 800; font-size: 13.5px;" onclick="alert('Opening Log New Bug Modal...')">
                ➕ Log New Bug
            </button>
        </div>
    </div>

    <!-- 3. Four Analytics KPI Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-top: 20px;">
        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid #EF4444;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="cnm-label-small">Open Bugs</span>
                <span style="font-size: 20px;">🐛</span>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: #EF4444; margin-top: 4px;"><?php echo max(3, $openCount); ?></div>
            <span style="font-size: 11px; color: var(--text-muted);">Requires Patch Fix</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-emerald);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="cnm-label-small">Resolved Bugs</span>
                <span style="font-size: 20px;">✅</span>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">12</div>
            <span style="font-size: 11px; color: var(--text-muted);">Patched in OS</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-gold);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="cnm-label-small">Fix Rate</span>
                <span style="font-size: 20px;">📈</span>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">85%</div>
            <span style="font-size: 11px; color: var(--text-muted);">Resolution Velocity</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid #3B82F6;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span class="cnm-label-small">Bugs This Week</span>
                <span style="font-size: 20px;">⚡</span>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: #3B82F6; margin-top: 4px;">3</div>
            <span style="font-size: 11px; color: var(--text-muted);">Current Cycle Logged</span>
        </div>
    </div>

    <!-- 4. Product Enhancement — Bug Categories Bar -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 18px 22px;">
        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--primary-gold); letter-spacing: 0.5px; margin-bottom: 10px;">
            🏷️ Bug Taxonomy Categories
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="cnm-cat-chip" style="background: rgba(59, 130, 246, 0.12); border-color: rgba(59, 130, 246, 0.3); color: #3B82F6;">🧠 Concept Bugs (5)</span>
            <span class="cnm-cat-chip" style="background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.3); color: var(--primary-gold);">⚡ Calculation Bugs (4)</span>
            <span class="cnm-cat-chip" style="background: rgba(167, 139, 250, 0.12); border-color: rgba(167, 139, 250, 0.3); color: #A78BFA;">⏱ Time Management Bugs (2)</span>
            <span class="cnm-cat-chip" style="background: rgba(16, 185, 129, 0.12); border-color: rgba(16, 185, 129, 0.3); color: var(--primary-emerald);">🎯 Accuracy Bugs (2)</span>
            <span class="cnm-cat-chip" style="background: rgba(6, 182, 212, 0.12); border-color: rgba(6, 182, 212, 0.3); color: #06B6D4;">📚 Revision Bugs (1)</span>
            <span class="cnm-cat-chip" style="background: rgba(239, 68, 68, 0.12); border-color: rgba(239, 68, 68, 0.3); color: #EF4444;">🔄 Habit Bugs (1)</span>
        </div>
    </div>

    <!-- 5. Filter & Search Toolbar -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 14px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; width: 100%;">
            <!-- Filter Tabs -->
            <div style="display: flex; gap: 8px;">
                <button class="cnm-tab-btn active">All Bugs (15)</button>
                <button class="cnm-tab-btn">Open (3)</button>
                <button class="cnm-tab-btn">Resolved (12)</button>
                <button class="cnm-tab-btn">Revisited (5)</button>
            </div>

            <!-- Search & Sort Controls -->
            <div style="display: flex; gap: 10px; align-items: center;">
                <input type="text" class="cnm-input" style="height: 36px; width: 180px; font-size: 12px; padding: 0 12px;" placeholder="🔍 Search bugs...">
                <select class="cnm-select" style="height: 36px; font-size: 12px; width: 130px;">
                    <option>All Subjects</option>
                    <option>Physics</option>
                    <option><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></option>
                    <option><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></option>
                </select>
                <select class="cnm-select" style="height: 36px; font-size: 12px; width: 120px;">
                    <option>Newest First</option>
                    <option>Oldest First</option>
                    <option>Highest Gravity</option>
                </select>
            </div>
        </div>
    </div>

    <!-- 6. Main Workspace Grid: Bug Table + Selected Bug Details Drawer -->
    <div class="cnm-bugs-main-grid" style="margin-top: 20px;">
        
        <!-- Bug Table Container -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; overflow-x: auto;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📋 Issue Register</h3>
                <span class="cnm-label-small cnm-badge-gold">Linear Issue Stream</span>
            </div>

            <table class="cnm-bug-table" style="margin-top: 14px; width: 100%;">
                <thead>
                    <tr>
                        <th>Bug ID</th>
                        <th>Title / Topic</th>
                        <th>Type</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Date Logged</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($weaknesses)): ?>
                        <?php foreach ($weaknesses as $idx => $w): 
                            $bugId = "#BUG-" . (105 - $idx);
                            $topicName = $w['topic_name'] ?? 'Topic Node';
                            $subjectName = $w['subject'] ?? 'Physics';
                        ?>
                        <tr class="<?php echo $idx === 0 ? 'selected-row' : ''; ?>">
                            <td><strong style="color: var(--primary-gold);"><?php echo $bugId; ?></strong></td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-primary);"><?php echo esc_html($topicName); ?></div>
                                <div style="font-size: 11px; color: var(--text-muted);">Sign error in algebraic calculation</div>
                            </td>
                            <td><span class="cnm-badge-chip" style="background: rgba(245,158,11,0.15); color: var(--primary-gold);">Calculation Error</span></td>
                            <td><span style="font-size: 12px; font-weight: 700; color: #3B82F6;"><?php echo esc_html($subjectName); ?></span></td>
                            <td><span class="cnm-status-badge open">Open</span></td>
                            <td style="font-size: 12px; color: var(--text-muted);"><?php echo date('d M Y', strtotime("-{$idx} days")); ?></td>
                            <td>
                                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Inspecting <?php echo $bugId; ?>...')">Inspect</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <!-- Baseline Demo Rows -->
                        <tr class="selected-row">
                            <td><strong style="color: var(--primary-gold);">#BUG-104</strong></td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-primary);">Electrostatics Potential Calculation</div>
                                <div style="font-size: 11px; color: var(--text-muted);">Mistook vector addition for scalar addition</div>
                            </td>
                            <td><span class="cnm-badge-chip" style="background: rgba(59,130,246,0.15); color: #3B82F6;">Concept Gap</span></td>
                            <td><span style="font-size: 12px; font-weight: 700; color: #3B82F6;">Physics</span></td>
                            <td><span class="cnm-status-badge open">Open</span></td>
                            <td style="font-size: 12px; color: var(--text-muted);">21 Jul 2026</td>
                            <td><button class="cnm-btn cnm-btn--secondary cnm-btn--small">Inspect</button></td>
                        </tr>
                        <tr>
                            <td><strong style="color: var(--primary-gold);">#BUG-103</strong></td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-primary);">Thermodynamics Entropy Sign Error</div>
                                <div style="font-size: 11px; color: var(--text-muted);">Calculation minus sign flip during integration</div>
                            </td>
                            <td><span class="cnm-badge-chip" style="background: rgba(245,158,11,0.15); color: var(--primary-gold);">Calculation Error</span></td>
                            <td><span style="font-size: 12px; font-weight: 700; color: #10B981;"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span></td>
                            <td><span class="cnm-status-badge resolved">Resolved</span></td>
                            <td style="font-size: 12px; color: var(--text-muted);">19 Jul 2026</td>
                            <td><button class="cnm-btn cnm-btn--secondary cnm-btn--small">Inspect</button></td>
                        </tr>
                        <tr>
                            <td><strong style="color: var(--primary-gold);">#BUG-102</strong></td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-primary);">Definite Integration Limits Swap</div>
                                <div style="font-size: 11px; color: var(--text-muted);">Careless limit substitution under time pressure</div>
                            </td>
                            <td><span class="cnm-badge-chip" style="background: rgba(167,139,250,0.15); color: #A78BFA;">Time Pressure</span></td>
                            <td><span style="font-size: 12px; font-weight: 700; color: #8B5CF6;"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span></td>
                            <td><span class="cnm-status-badge revisited">Revisited</span></td>
                            <td style="font-size: 12px; color: var(--text-muted);">18 Jul 2026</td>
                            <td><button class="cnm-btn cnm-btn--secondary cnm-btn--small">Inspect</button></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Right Side Drawer: Selected Bug Details Panel -->
        <div class="cnm-card cnm-glass-card cnm-bug-drawer-panel" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <div>
                    <span class="cnm-badge-gold" style="font-size: 10px; padding: 2px 8px;">SELECTED ISSUE</span>
                    <h4 style="margin: 4px 0 0 0; font-size: 16px; font-weight: 800; color: var(--text-primary);">#BUG-104 Details</h4>
                </div>
                <span class="cnm-status-badge open">Open</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px; font-size: 12.5px;">
                <div>
                    <span class="cnm-label-small">Title / Topic</span>
                    <div style="font-weight: 700; color: var(--text-primary); margin-top: 2px;">Electrostatics Potential Calculation</div>
                </div>

                <div style="display: flex; justify-content: space-between;">
                    <div>
                        <span class="cnm-label-small">Subject</span>
                        <div style="font-weight: 700; color: #3B82F6; margin-top: 2px;">Physics</div>
                    </div>
                    <div>
                        <span class="cnm-label-small">Bug Type</span>
                        <div style="font-weight: 700; color: var(--primary-gold); margin-top: 2px;">Concept Gap</div>
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small">Question Context</span>
                    <div style="padding: 10px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 6px; color: var(--text-secondary); margin-top: 4px; font-size: 11.5px;">
                        Q14: Calculate net electric potential at point P due to charge pair (+q, -q).
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small" style="color: #EF4444;">Root Cause Analysis</span>
                    <div style="padding: 10px; background: rgba(239,68,68,0.05); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; color: var(--text-primary); margin-top: 4px; font-size: 11.5px;">
                        Confused scalar electric potential with vector field addition. Treated charge signs as directional arrows instead of scalar quantities.
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small" style="color: var(--primary-emerald);">Correct Approach (Patch)</span>
                    <div style="padding: 10px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.2); border-radius: 6px; color: var(--text-primary); margin-top: 4px; font-size: 11.5px;">
                        Potential V is algebraic scalar sum V = V1 + V2 = (k*q/r1) + (k*(-q)/r2). No vector components required.
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small" style="color: var(--primary-gold);">What I Will Do Next Time</span>
                    <div style="padding: 10px; background: rgba(245,158,11,0.05); border: 1px solid rgba(245,158,11,0.2); border-radius: 6px; color: var(--text-primary); margin-top: 4px; font-size: 11.5px;">
                        Write "V IS A SCALAR" at top of scratch paper before solving electrostatics potential questions.
                    </div>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <button class="cnm-btn cnm-btn--primary cnm-btn--small" style="flex: 1; justify-content: center; height: 38px; font-weight: 800;" onclick="alert('Bug #BUG-104 marked as Resolved!')">
                        ✓ Mark Resolved
                    </button>
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" style="height: 38px;" onclick="alert('Editing bug details...')">
                        Edit Bug
                    </button>
                </div>
            </div>
        </div>

    </div>

    <!-- 7. Future-Ready AI Pattern Detection Card -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px; border-left: 4px solid #A78BFA;">
        <div style="display: flex; align-items: flex-start; gap: 14px;">
            <div style="font-size: 26px;">🤖</div>
            <div>
                <span class="cnm-label-small" style="color: #A78BFA;">FUTURE READY • AI ENGINE SLOT</span>
                <h4 style="margin: 4px 0 6px 0; font-size: 16px; font-weight: 800; color: var(--text-primary);">AI Pattern Detection & Root Cause Synthesis</h4>
                <p style="margin: 0; font-size: 13px; color: var(--text-secondary); line-height: 1.5;">
                    AI Coach automatically clusters your error telemetry across tests to detect systemic flaws (e.g. 42% of calculation errors occur in the last 15 minutes of tests).
                </p>
            </div>
        </div>
    </div>

    <!-- 8. Bottom Analytics (3 Insight Cards with Circular Visual Gauges) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 20px;">
        
        <!-- Most Common Bug -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; text-align: center;">
            <span class="cnm-label-small cnm-badge-gold">System Metric</span>
            <h4 style="margin: 6px 0 2px 0; font-size: 15px; font-weight: 800; color: var(--text-primary);">Most Common Bug</h4>
            <div style="position: relative; width: 90px; height: 90px; margin: 12px auto 0 auto; display: flex; align-items: center; justify-content: center;">
                <svg width="90" height="90" viewBox="0 0 90 90">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="7" fill="none" r="36" cx="45" cy="45"/>
                    <circle stroke="var(--primary-gold)" stroke-width="7" fill="none" r="36" cx="45" cy="45" stroke-dasharray="226" stroke-dashoffset="131" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
                <span style="position: absolute; font-size: 14px; font-weight: 800; color: var(--primary-gold);">42%</span>
            </div>
            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary); margin-top: 8px;">Calculation Error</div>
        </div>

        <!-- Most Affected Subject -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; text-align: center;">
            <span class="cnm-label-small" style="color: #3B82F6;">Distribution</span>
            <h4 style="margin: 6px 0 2px 0; font-size: 15px; font-weight: 800; color: var(--text-primary);">Most Affected Subject</h4>
            <div style="position: relative; width: 90px; height: 90px; margin: 12px auto 0 auto; display: flex; align-items: center; justify-content: center;">
                <svg width="90" height="90" viewBox="0 0 90 90">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="7" fill="none" r="36" cx="45" cy="45"/>
                    <circle stroke="#3B82F6" stroke-width="7" fill="none" r="36" cx="45" cy="45" stroke-dasharray="226" stroke-dashoffset="117" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
                <span style="position: absolute; font-size: 14px; font-weight: 800; color: #3B82F6;">48%</span>
            </div>
            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary); margin-top: 8px;">Physics</div>
        </div>

        <!-- Most Buggy Topic -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; text-align: center;">
            <span class="cnm-label-small" style="color: #EF4444;">High Gravity Focus</span>
            <h4 style="margin: 6px 0 2px 0; font-size: 15px; font-weight: 800; color: var(--text-primary);">Most Buggy Topic</h4>
            <div style="position: relative; width: 90px; height: 90px; margin: 12px auto 0 auto; display: flex; align-items: center; justify-content: center;">
                <svg width="90" height="90" viewBox="0 0 90 90">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="7" fill="none" r="36" cx="45" cy="45"/>
                    <circle stroke="#EF4444" stroke-width="7" fill="none" r="36" cx="45" cy="45" stroke-dasharray="226" stroke-dashoffset="85" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
                <span style="position: absolute; font-size: 14px; font-weight: 800; color: #EF4444;">62%</span>
            </div>
            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary); margin-top: 8px;">Rotational Motion</div>
        </div>

    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REWIRE -> Bug Tracker Software Inspired UI Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-bug-tracker-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-bugs-header-bar {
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

.cnm-bugs-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(239, 68, 68, 0.12);
    border: 1px solid rgba(239, 68, 68, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-bugs-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-bugs-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-bugs-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-bugs-chip {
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

.cnm-bugs-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-bugs-chip-val {
    font-size: 13px;
    font-weight: 800;
}

.cnm-bugs-hero-card {
    padding: 22px 26px;
    border-left: 4px solid #EF4444;
}

.cnm-cat-chip {
    font-size: 11.5px;
    font-weight: 700;
    padding: 6px 12px;
    border-radius: 20px;
    border: 1px solid;
}

.cnm-tab-btn {
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    color: var(--text-secondary);
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
}

.cnm-tab-btn.active, .cnm-tab-btn:hover {
    background: var(--primary-gold);
    color: #000;
    border-color: var(--primary-gold);
}

.cnm-bugs-main-grid {
    display: grid;
    grid-template-columns: 1fr 320px;
    gap: 20px;
}

.cnm-bug-table {
    border-collapse: collapse;
    font-size: 12.5px;
}

.cnm-bug-table th {
    text-align: left;
    padding: 10px 12px;
    color: var(--text-muted);
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid var(--border-color);
}

.cnm-bug-table td {
    padding: 14px 12px;
    border-bottom: 1px solid rgba(255,255,255,0.04);
}

.cnm-bug-table tr.selected-row {
    background: rgba(245, 158, 11, 0.05);
}

.cnm-badge-chip {
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
}

.cnm-status-badge {
    padding: 3px 10px;
    border-radius: 12px;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
}

.cnm-status-badge.open {
    background: rgba(239, 68, 68, 0.15);
    color: #EF4444;
    border: 1px solid rgba(239, 68, 68, 0.3);
}

.cnm-status-badge.resolved {
    background: rgba(16, 185, 129, 0.15);
    color: var(--primary-emerald);
    border: 1px solid rgba(16, 185, 129, 0.3);
}

.cnm-status-badge.revisited {
    background: rgba(139, 92, 246, 0.15);
    color: #8B5CF6;
    border: 1px solid rgba(139, 92, 246, 0.3);
}

@media (max-width: 1050px) {
    .cnm-bugs-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>
