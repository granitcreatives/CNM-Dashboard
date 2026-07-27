<?php
/**
 * Component: REFOCUS -> Weekly Power Planner Visual Execution Dashboard
 * 
 * Premium visual execution dashboard for weekly focus block allocation.
 * Features:
 * - 80-85% expanded planner width layout
 * - Exact Subject Color Palette (Physics Blue, Chem Green, Math Purple, Tests Orange, Mocks Red, Planning Cyan, Revision Navy)
 * - Premium Task Block Cards with Subject Tag, Chapter Name, and Status Badge
 * - 120px Row Heights with Glassmorphism and Drop Shadows
 * - Right Sidebar with Week Summary, Focus Subjects, Upcoming Mock, and AI Recommendation
 * - Bottom Coaching Tip
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$activeDays = max(0, (int) ($dto->activeStudyDays ?? 0));
$currentDay = min(90, max(1, $activeDays));
$currentWeek = (int) ceil($currentDay / 7);

$missions = $dto->dailyMissions ?? [];
$completedCount = 0;
foreach ($missions as $m) {
    if (!empty($m['is_completed'])) {
        $completedCount++;
    }
}
$totalCount = count($missions);
$pendingCount = max(0, $totalCount - $completedCount);
$completionRate = $totalCount > 0 ? round(($completedCount / $totalCount) * 100) : 0;

$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$timeBlocks  = [
    'Morning'      => '06:00 - 09:00',
    'Late Morning' => '09:00 - 12:00',
    'Afternoon'    => '12:00 - 15:00',
    'Evening'      => '15:00 - 18:00',
    'Night'        => '18:00 - 21:00'
];

$todayDayName = date('l');
?>
<div class="cnm-planner-wrapper" id="refocusPlannerWrapper">

    <!-- 1. Hero Header Bar -->
    <div class="cnm-planner-header-bar">
        <div class="cnm-planner-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-planner-icon-badge">⚡</div>
                <div>
                    <h2 class="cnm-planner-main-title">Weekly Power Planner</h2>
                    <p class="cnm-planner-sub-title">Visual execution dashboard for weekly focus block allocation and subject balance.</p>
                </div>
            </div>
        </div>

        <div class="cnm-planner-header-nav">
            <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Previous week archive ready.')">← Prev Week</button>
            <span class="cnm-planner-week-chip">Week <?php echo $currentWeek; ?> of 13</span>
            <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Next week schedule ready.')">Next Week →</button>
        </div>
    </div>

    <!-- 2. Top Controls & Color System Legend -->
    <div class="cnm-planner-controls-bar">
        <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap;">
            <select class="cnm-select" style="height: 40px; font-size: 13px; min-width: 200px;">
                <option>Week <?php echo $currentWeek; ?> (Current Week)</option>
                <option>Week <?php echo max(1, $currentWeek - 1); ?></option>
                <option>Week <?php echo min(13, $currentWeek + 1); ?></option>
            </select>

            <div class="cnm-planner-view-toggle">
                <button class="cnm-toggle-btn active">Weekly View</button>
                <button class="cnm-toggle-btn">Daily View</button>
            </div>
        </div>

        <!-- Subject Color Palette Legend -->
        <div class="cnm-planner-legend">
            <span class="cnm-legend-item tag-physics">Physics</span>
            <span class="cnm-legend-item tag-chemistry"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span>
            <span class="cnm-legend-item tag-math"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span>
            <span class="cnm-legend-item tag-tests">Tests</span>
            <span class="cnm-legend-item tag-mocks">Mocks</span>
            <span class="cnm-legend-item tag-planning">Planning</span>
            <span class="cnm-legend-item tag-revision">Revision</span>
        </div>

        <button class="cnm-btn cnm-btn--primary cnm-btn--small" onclick="alert('+ Add Focus Task: Feature ready for input.')">+ Add Task</button>
    </div>

    <!-- 3. Main Workspace Grid Layout (80-85% Expanded Grid + 320px Right Sidebar) -->
    <div class="cnm-planner-grid-layout">

        <!-- MAIN PLANNER CONTAINER -->
        <div class="cnm-planner-grid-container">
            <div class="cnm-card cnm-glass-card" style="padding: 20px; overflow-x: auto; box-shadow: 0 12px 32px rgba(0,0,0,0.4);">
                
                <table class="cnm-planner-table">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Time Block</th>
                            <?php foreach ($daysOfWeek as $day): ?>
                            <th class="<?php echo ($day === $todayDayName) ? 'today-col' : ''; ?>">
                                <div style="font-size: 13px; font-weight: 800;"><?php echo strtoupper(substr($day, 0, 3)); ?></div>
                                <div style="font-size: 10.5px; opacity: 0.7; font-weight: 600; text-transform: none; margin-top: 2px;"><?php echo $day; ?></div>
                                <?php if ($day === $todayDayName): ?>
                                <span class="today-badge">TODAY</span>
                                <?php endif; ?>
                            </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($timeBlocks as $blockName => $blockTime): ?>
                        <tr>
                            <td class="time-block-label">
                                <strong><?php echo $blockName; ?></strong>
                                <span><?php echo $blockTime; ?></span>
                            </td>
                            <?php foreach ($daysOfWeek as $dayIndex => $day): ?>
                            <td class="planner-cell <?php echo ($day === $todayDayName) ? 'today-cell' : ''; ?>">
                                <?php if ($day === $todayDayName && !empty($missions)): ?>
                                    <?php 
                                    $m = $missions[$dayIndex % count($missions)] ?? null;
                                    if ($m):
                                        $tagClass = ($dayIndex % 3 === 0) ? 'tag-physics' : (($dayIndex % 3 === 1) ? 'tag-chemistry' : 'tag-math');
                                        $subjName = ($dayIndex % 3 === 0) ? 'Physics' : (($dayIndex % 3 === 1) ? ($showBio ? 'Biology' : 'Chemistry') : ($showBio ? 'Chemistry' : 'Mathematics'));
                                    ?>
                                    <!-- Large Premium Task Block Card -->
                                    <div class="cnm-task-card <?php echo $tagClass; ?>">
                                        <div class="cnm-task-header">
                                            <span class="cnm-task-tag"><?php echo $subjName; ?></span>
                                            <span class="cnm-task-status-pill"><?php echo !empty($m['is_completed']) ? '✅ Done' : '⏱️ Active'; ?></span>
                                        </div>
                                        <div class="cnm-task-title"><?php echo esc_html($m['title'] ?? 'Focus Block'); ?></div>
                                        <div class="cnm-task-meta">
                                            <span>Focus Block #<?php echo $dayIndex + 1; ?></span>
                                            <span>25 mins</span>
                                        </div>
                                    </div>
                                    <?php else: ?>
                                    <span class="empty-cell-text">No Tasks Planned Yet</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="empty-cell-text">No Tasks Planned Yet</span>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            </div>
        </div>

        <!-- RIGHT SIDEBAR (320px Width Matching Reference) -->
        <div class="cnm-planner-sidebar">
            
            <!-- Week Execution Progress Summary Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📋 Week Summary</h3>
                    <span class="cnm-label-small cnm-badge-gold">Execution</span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                        <span style="color: var(--text-secondary);">Total Tasks:</span>
                        <span style="font-weight: 800; color: var(--text-primary); font-size: 15px;"><?php echo $totalCount > 0 ? $totalCount : '0'; ?></span>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                        <span style="color: var(--text-secondary);">Completed:</span>
                        <span style="font-weight: 800; color: var(--primary-emerald); font-size: 15px;"><?php echo $completedCount; ?></span>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                        <span style="color: var(--text-secondary);">Pending:</span>
                        <span style="font-weight: 800; color: var(--primary-gold); font-size: 15px;"><?php echo $pendingCount; ?></span>
                    </div>

                    <div style="margin-top: 4px;">
                        <div style="display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; margin-bottom: 6px;">
                            <span>Completion Rate</span>
                            <span style="color: var(--primary-gold);"><?php echo $completionRate; ?>%</span>
                        </div>
                        <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                            <div style="width: <?php echo max(5, $completionRate); ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%);"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Focus Subjects Distribution Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">🎯 Focus Subjects</h3>
                    <span class="cnm-label-small cnm-badge-purple"><?php echo esc_html($targetExam); ?></span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                    <div class="cnm-subject-focus-item tag-physics">
                        <span>Physics Focus</span>
                        <strong><?php echo ($dto->subjectTestCounts['physics'] ?? 0); ?> Tests</strong>
                    </div>
                    <div class="cnm-subject-focus-item tag-chemistry">
                        <span><?php echo $showBio ? 'Biology' : 'Chemistry'; ?> Focus</span>
                        <strong><?php echo ($dto->subjectTestCounts['chemistry'] ?? 0); ?> Tests</strong>
                    </div>
                    <div class="cnm-subject-focus-item tag-math">
                        <span><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?> Focus</span>
                        <strong><?php echo ($dto->subjectTestCounts['mathematics'] ?? 0); ?> Tests</strong>
                    </div>
                </div>
            </div>

            <!-- Upcoming Mock Test Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">🚨 Upcoming Mock Test</h3>
                    <span class="cnm-label-small" style="color: #EF4444;">Target</span>
                </div>
                <div style="padding: 8px 0;">
                    <div style="font-size: 14px; font-weight: 800; color: var(--text-primary);">Full Syllabus Mock Diagnostic</div>
                    <div style="font-size: 12px; color: var(--text-secondary); margin-top: 4px;">Scheduled for Sunday • 3-Hour Timed Attempt</div>
                    <span class="cnm-badge-purple" style="display: inline-block; font-size: 10.5px; margin-top: 10px; padding: 3px 10px; border-radius: 4px;">
                        <?php echo (int)$dto->testsCount; ?> Previous Attempts Logged
                    </span>
                </div>
            </div>

            <!-- AI Weekly Recommendation Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-purple);">
                <div style="font-size: 12px; font-weight: 800; color: #A78BFA; text-transform: uppercase; margin-bottom: 4px;">🤖 AI Weekly Strategy</div>
                <p style="font-size: 12.5px; color: var(--text-primary); line-height: 1.5; margin: 0;">
                    <?php if (!empty($dto->weaknesses)): ?>
                        Allocate evening time blocks to <strong><?php echo esc_html($dto->weaknesses[0]['topic_name']); ?></strong> to optimize your weekly readiness curve.
                    <?php else: ?>
                        Maintain balanced focus distribution across Physics, Chemistry, and Math throughout this week.
                    <?php endif; ?>
                </p>
            </div>

        </div>

    </div>

    <!-- 4. Bottom Coaching Tip Strip -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 20px 24px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="font-size: 28px;">💡</div>
            <div>
                <h4 style="margin: 0 0 3px 0; font-size: 14.5px; font-weight: 800; color: var(--primary-gold);">Weekly Power Planning Execution Tip</h4>
                <p style="margin: 0; font-size: 13px; color: var(--text-primary); line-height: 1.4;">
                    "A plan is not Google Calendar. Allocate focus blocks based on subject weakness gravity rather than fixed clock times."
                </p>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Weekly Power Planner Premium SaaS Presentation Styles
   Color Mapping:
   Physics -> Blue (#3B82F6)
   Chemistry -> Green (#10B981)
   Mathematics -> Purple (#8B5CF6)
   Tests -> Orange (#F59E0B)
   Mocks -> Red (#EF4444)
   Planning -> Cyan (#06B6D4)
   Revision -> Navy (#1E3A8A)
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-planner-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-planner-header-bar {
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

.cnm-planner-icon-badge {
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

.cnm-planner-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-planner-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-planner-header-nav {
    display: flex;
    align-items: center;
    gap: 12px;
}

.cnm-planner-week-chip {
    padding: 8px 16px;
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    font-size: 13px;
    font-weight: 800;
    color: var(--primary-gold);
}

/* Controls Bar & Legend */
.cnm-planner-controls-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.55));
    border: 1px solid var(--border-color);
    border-radius: 14px;
    padding: 14px 22px;
    margin-bottom: 20px;
    backdrop-filter: blur(10px);
}

.cnm-planner-view-toggle {
    display: flex;
    background: rgba(0,0,0,0.35);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 3px;
}

.cnm-toggle-btn {
    padding: 6px 14px;
    background: transparent;
    border: none;
    color: var(--text-secondary);
    font-size: 12px;
    font-weight: 600;
    border-radius: 6px;
    cursor: pointer;
}
.cnm-toggle-btn.active {
    background: var(--primary-gold);
    color: #000;
    font-weight: 800;
}

.cnm-planner-legend {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
}

.cnm-legend-item {
    font-size: 10.5px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Exact Color Palette Tags */
.tag-physics   { background: rgba(59, 130, 246, 0.15) !important; color: #60A5FA !important; border: 1px solid rgba(59, 130, 246, 0.35) !important; box-shadow: 0 2px 10px rgba(59, 130, 246, 0.15); }
.tag-chemistry { background: rgba(16, 185, 129, 0.15) !important; color: #34D399 !important; border: 1px solid rgba(16, 185, 129, 0.35) !important; box-shadow: 0 2px 10px rgba(16, 185, 129, 0.15); }
.tag-math      { background: rgba(139, 92, 246, 0.15) !important; color: #A78BFA !important; border: 1px solid rgba(139, 92, 246, 0.35) !important; box-shadow: 0 2px 10px rgba(139, 92, 246, 0.15); }
.tag-tests     { background: rgba(245, 158, 11, 0.15) !important; color: #FBBF24 !important; border: 1px solid rgba(245, 158, 11, 0.35) !important; box-shadow: 0 2px 10px rgba(245, 158, 11, 0.15); }
.tag-mocks     { background: rgba(239, 68, 68, 0.15) !important;  color: #F87171 !important; border: 1px solid rgba(239, 68, 68, 0.35) !important; box-shadow: 0 2px 10px rgba(239, 68, 68, 0.15); }
.tag-planning  { background: rgba(6, 182, 212, 0.15) !important;  color: #22D3EE !important; border: 1px solid rgba(6, 182, 212, 0.35) !important; box-shadow: 0 2px 10px rgba(6, 182, 212, 0.15); }
.tag-revision  { background: rgba(30, 58, 138, 0.3) !important;   color: #93C5FD !important; border: 1px solid rgba(30, 58, 138, 0.5) !important; box-shadow: 0 2px 10px rgba(30, 58, 138, 0.2); }

/* Main Grid Layout (80-85% Grid + 320px Sidebar) */
.cnm-planner-grid-layout {
    display: grid;
    grid-template-columns: 1fr 320px;
    gap: 20px;
}

.cnm-planner-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 6px;
    font-size: 13px;
}

.cnm-planner-table th {
    padding: 14px 10px;
    text-align: center;
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    color: var(--text-secondary);
}

.cnm-planner-table th.today-col {
    background: rgba(245, 158, 11, 0.08);
    color: var(--primary-gold);
    border-color: rgba(245, 158, 11, 0.4);
}

.today-badge {
    display: inline-block;
    font-size: 9px;
    font-weight: 800;
    color: #000;
    background: var(--primary-gold);
    padding: 1px 6px;
    border-radius: 4px;
    margin-top: 4px;
}

.time-block-label {
    padding: 16px 12px;
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    text-align: left;
    vertical-align: middle;
    width: 120px;
}
.time-block-label strong {
    display: block;
    font-size: 13px;
    color: var(--text-primary);
    font-weight: 800;
}
.time-block-label span {
    font-size: 10.5px;
    color: var(--text-muted);
    font-weight: 600;
}

.planner-cell {
    padding: 6px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    vertical-align: top;
    height: 125px; /* 120-130px height matching reference */
    background: rgba(0,0,0,0.25);
    transition: background 0.2s;
}
.planner-cell.today-cell {
    background: rgba(245, 158, 11, 0.03);
    border-color: rgba(245, 158, 11, 0.2);
}

.empty-cell-text {
    font-size: 10px;
    color: var(--text-muted);
    font-style: italic;
    display: block;
    text-align: center;
    margin-top: 48px;
    opacity: 0.5;
}

/* Large Premium Task Block Cards */
.cnm-task-card {
    padding: 10px 12px;
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    height: 100%;
    backdrop-filter: blur(8px);
}

.cnm-task-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-task-tag {
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.cnm-task-status-pill {
    font-size: 9.5px;
    font-weight: 700;
    opacity: 0.9;
}

.cnm-task-title {
    font-size: 12px;
    font-weight: 800;
    line-height: 1.3;
    margin: 4px 0;
}

.cnm-task-meta {
    display: flex;
    justify-content: space-between;
    font-size: 10px;
    opacity: 0.75;
    font-weight: 600;
}

.cnm-planner-sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.cnm-subject-focus-item {
    padding: 12px 14px;
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    font-weight: 700;
}

@media (max-width: 1100px) {
    .cnm-planner-grid-layout {
        grid-template-columns: 1fr;
    }
}
</style>
