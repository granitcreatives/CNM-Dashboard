<?php
/**
 * Component: REFOCUS -> 90-Day Exam Blueprint Strategic Roadmap
 * 
 * Strategic 90-day execution roadmap for JEE/NEET rank acceleration.
 * Premium 2-column SaaS layout: Left-side Input & Target Parameters Panel,
 * 3-Phase Execution Roadmap with Circular Completion Indicators,
 * Weekly Focus Distribution, and Bottom Strategy Callout Strip.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$activeDays = max(0, (int) ($dto->activeStudyDays ?? 0));
$currentDay = min(90, max(1, $activeDays));
$currentWeek = (int) ceil($currentDay / 7);
$completionPct = min(100, round(($activeDays / 90) * 100, 1));
$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;

// Determine Month Phases
if ($activeDays <= 30) {
    $currentPhaseLabel = "Phase 1: Foundation & Recovery";
    $p1Status = "In Progress";
    $p2Status = "Locked";
    $p3Status = "Locked";
    $p1Pct = min(100, round(($activeDays / 30) * 100));
    $p2Pct = 0;
    $p3Pct = 0;
} elseif ($activeDays <= 60) {
    $currentPhaseLabel = "Phase 2: Acceleration";
    $p1Status = "Completed";
    $p2Status = "In Progress";
    $p3Status = "Locked";
    $p1Pct = 100;
    $p2Pct = min(100, round((($activeDays - 30) / 30) * 100));
    $p3Pct = 0;
} else {
    $currentPhaseLabel = "Phase 3: Domination";
    $p1Status = "Completed";
    $p2Status = "Completed";
    $p3Status = "In Progress";
    $p1Pct = 100;
    $p2Pct = 100;
    $p3Pct = min(100, round((($activeDays - 60) / 30) * 100));
}

// Risk Audits
$lowPracticeRisk = ($dto->focusCount < 5);
$consistencyRisk = ($dto->streakCount < 3);
?>
<div class="cnm-blueprint-wrapper" id="refocusBlueprintWrapper">

    <!-- 1. Header Bar -->
    <div class="cnm-blueprint-header-bar">
        <div class="cnm-blueprint-title-block">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div class="cnm-blueprint-icon-badge">📐</div>
                <div>
                    <h2 class="cnm-blueprint-main-title">90-Day Exam Execution Blueprint</h2>
                    <p class="cnm-blueprint-sub-title">Strategic execution roadmap for <?php echo esc_html($targetExam); ?> rank band upgrade and milestone tracking.</p>
                </div>
            </div>
        </div>

        <div class="cnm-blueprint-header-stats">
            <div class="cnm-blueprint-chip">
                <span class="cnm-blueprint-chip-label">Execution Day</span>
                <span class="cnm-blueprint-chip-val" style="color: var(--primary-gold);">Day <?php echo $currentDay; ?> / 90</span>
            </div>
            <div class="cnm-blueprint-chip">
                <span class="cnm-blueprint-chip-label">Blueprint Completion</span>
                <span class="cnm-blueprint-chip-val" style="color: var(--primary-emerald);"><?php echo $completionPct; ?>%</span>
            </div>
        </div>
    </div>

    <!-- 2. Main 2-Column Dashboard Layout (Left: Input Panel | Right: Roadmap & Focus) -->
    <div class="cnm-blueprint-main-layout">

        <!-- LEFT SIDE: Target Parameters & Input Panel -->
        <div class="cnm-blueprint-input-panel">
            <div class="cnm-card cnm-glass-card" style="height: 100%; display: flex; flex-direction: column; gap: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                    <h3 class="cnm-title-section">📋 Target Parameters</h3>
                    <span class="cnm-label-small cnm-badge-gold">Execution Model</span>
                </div>

                <!-- Parameter 1: Current Score -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Current Cognitive Score</span>
                    <div class="cnm-param-val" style="color: var(--primary-emerald);">
                        <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessScore) . '%' : 'No Data Yet'; ?>
                    </div>
                    <span class="cnm-param-sub"><?php echo !empty($dto->readinessUnlocked) ? 'Rank Engine Verified' : 'Collecting telemetry evidence'; ?></span>
                </div>

                <!-- Parameter 2: Target Score / Band -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Target Performance Band</span>
                    <div class="cnm-param-val" style="color: var(--primary-gold); font-size: 16px; margin-top: 4px;">
                        <?php echo esc_html($dto->potentialBand ?? 'Gold Tier (Top 10%)'); ?>
                    </div>
                    <span class="cnm-param-sub">Target Band Upgrade</span>
                </div>

                <!-- Parameter 3: Target Exam & Date -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Target Exam Domain</span>
                    <div style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-top: 2px;">
                        <?php echo esc_html($targetExam); ?> Aspirant Track
                    </div>
                    <span class="cnm-param-sub">Syllabus Scope: 90-Day Sprint</span>
                </div>

                <!-- Parameter 4: Daily Study Hours -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Daily Focus Engagement</span>
                    <div class="cnm-param-val" style="color: #A78BFA;">
                        <?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs/day' : 'No Data Yet'; ?>
                    </div>
                    <span class="cnm-param-sub"><?php echo $weeklyActiveHrs > 0 ? "{$weeklyActiveHrs} total weekly focus hrs" : 'No focus sessions logged yet'; ?></span>
                </div>

                <!-- Parameter 5: Data Confidence -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Data Confidence Index</span>
                    <div style="font-size: 16px; font-weight: 700; color: var(--text-primary); margin-top: 2px;">
                        <?php echo (int)($dto->confidenceScore ?? 0); ?>%
                    </div>
                    <span class="cnm-param-sub"><?php echo esc_html($dto->confidenceStatus ?? 'Collecting Data'); ?></span>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDE: Plan Summary Cards, Roadmap & Focus Distribution -->
        <div class="cnm-blueprint-workspace">
            
            <!-- Plan Summary Top Cards (3 Cards) -->
            <div class="cnm-blueprint-grid-3col" style="margin-bottom: 20px;">
                <div class="cnm-card cnm-glass-card" style="padding: 16px;">
                    <span class="cnm-label-small">Active Execution Phase</span>
                    <div style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">
                        <?php echo esc_html($currentPhaseLabel); ?>
                    </div>
                    <span style="font-size: 11px; color: var(--text-muted);">Week <?php echo $currentWeek; ?> of 13</span>
                </div>

                <div class="cnm-card cnm-glass-card" style="padding: 16px;">
                    <span class="cnm-label-small">Active Study Days</span>
                    <div style="font-size: 22px; font-weight: 800; color: var(--primary-emerald); margin-top: 2px;">
                        <?php echo (int) $activeDays; ?> Days
                    </div>
                    <span style="font-size: 11px; color: var(--text-muted);">Recorded study telemetry</span>
                </div>

                <div class="cnm-card cnm-glass-card" style="padding: 16px;">
                    <span class="cnm-label-small">Overall Roadmap Completion</span>
                    <div style="font-size: 22px; font-weight: 800; color: #A78BFA; margin-top: 2px;">
                        <?php echo $completionPct; ?>%
                    </div>
                    <span style="font-size: 11px; color: var(--text-muted);">90-day progress tracker</span>
                </div>
            </div>

            <!-- Large Horizontal 90-Day Execution Roadmap (3 Phases) -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 20px;">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">🛣️ 90-Day Strategic Execution Roadmap</h3>
                    <span class="cnm-label-small cnm-badge-gold">Phase Breakdown</span>
                </div>

                <div class="cnm-blueprint-roadmap-grid" style="margin-top: 16px;">
                    <!-- Phase 1 Card -->
                    <div class="cnm-phase-card status-<?php echo strtolower(str_replace(' ', '-', $p1Status)); ?>">
                        <div class="cnm-phase-header">
                            <span class="cnm-phase-tag">Phase 1 (Days 1–30)</span>
                            <span class="cnm-phase-badge status-<?php echo strtolower(str_replace(' ', '-', $p1Status)); ?>"><?php echo $p1Status; ?></span>
                        </div>
                        <h4 class="cnm-phase-title">Foundation & Recovery</h4>
                        <p class="cnm-phase-desc">Establish study routine, complete baseline diagnostic tests, and map core subject weakness gravity nodes.</p>

                        <!-- Circular Progress Ring Indicator -->
                        <div class="cnm-phase-circle-wrap">
                            <div class="cnm-phase-circle">
                                <span><?php echo $p1Pct; ?>%</span>
                            </div>
                            <span style="font-size: 11px; color: var(--text-secondary); font-weight: 600;">Phase Progress</span>
                        </div>
                    </div>

                    <!-- Phase 2 Card -->
                    <div class="cnm-phase-card status-<?php echo strtolower(str_replace(' ', '-', $p2Status)); ?>">
                        <div class="cnm-phase-header">
                            <span class="cnm-phase-tag">Phase 2 (Days 31–60)</span>
                            <span class="cnm-phase-badge status-<?php echo strtolower(str_replace(' ', '-', $p2Status)); ?>"><?php echo $p2Status; ?></span>
                        </div>
                        <h4 class="cnm-phase-title">Acceleration</h4>
                        <p class="cnm-phase-desc">Target high-gravity weaknesses, execute high-volume practice, and elevate readiness to 75%+.</p>

                        <!-- Circular Progress Ring Indicator -->
                        <div class="cnm-phase-circle-wrap">
                            <div class="cnm-phase-circle">
                                <span><?php echo $p2Pct; ?>%</span>
                            </div>
                            <span style="font-size: 11px; color: var(--text-secondary); font-weight: 600;">Phase Progress</span>
                        </div>
                    </div>

                    <!-- Phase 3 Card -->
                    <div class="cnm-phase-card status-<?php echo strtolower(str_replace(' ', '-', $p3Status)); ?>">
                        <div class="cnm-phase-header">
                            <span class="cnm-phase-tag">Phase 3 (Days 61–90)</span>
                            <span class="cnm-phase-badge status-<?php echo strtolower(str_replace(' ', '-', $p3Status)); ?>"><?php echo $p3Status; ?></span>
                        </div>
                        <h4 class="cnm-phase-title">Domination</h4>
                        <p class="cnm-phase-desc">Full-length mock test autopsies, speed optimization, and predicted rank band upgrade.</p>

                        <!-- Circular Progress Ring Indicator -->
                        <div class="cnm-phase-circle-wrap">
                            <div class="cnm-phase-circle">
                                <span><?php echo $p3Pct; ?>%</span>
                            </div>
                            <span style="font-size: 11px; color: var(--text-secondary); font-weight: 600;">Phase Progress</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Weekly Focus Distribution & Risk Audit Grid -->
            <div class="cnm-blueprint-grid-2col" style="margin-bottom: 20px;">
                <!-- Weekly Focus Distribution Card -->
                <div class="cnm-card cnm-glass-card">
                    <div class="cnm-card-header">
                        <h3 class="cnm-title-section">📊 Weekly Focus Distribution</h3>
                        <span class="cnm-label-small" style="color: var(--primary-gold);">Subject Breakdown</span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px;">
                        <?php
                        $subjectsList = $showBio 
                            ? ['Physics' => 'physics', 'Chemistry' => 'chemistry', 'Biology' => 'biology']
                            : ['Physics' => 'physics', 'Chemistry' => 'chemistry', 'Mathematics' => 'mathematics'];

                        foreach ($subjectsList as $label => $key):
                            $count = $dto->subjectTestCounts[$key] ?? 0;
                            $score = $dto->subjectReadiness[$key] ?? null;
                        ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px;">
                            <span style="font-size: 13.5px; font-weight: 700; color: var(--text-primary);"><?php echo $label; ?> Focus</span>
                            <span style="font-size: 12px; font-weight: 700; color: <?php echo $count > 0 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                <?php echo $count > 0 ? "{$count} Tests Logged" : 'No Data Yet'; ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Risk Audit Indicators Card -->
                <div class="cnm-card cnm-glass-card">
                    <div class="cnm-card-header">
                        <h3 class="cnm-title-section">⚠️ Risk Audit Indicators</h3>
                        <span class="cnm-label-small" style="color: #F43F5E;">Health Check</span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(255,255,255,0.02); border-radius: 8px; font-size: 12.5px;">
                            <span>Behind Schedule Risk:</span>
                            <span style="font-weight: 700; color: <?php echo $activeDays >= 7 ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;">
                                <?php echo $activeDays >= 7 ? 'On Track' : 'Baseline Calibration'; ?>
                            </span>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(255,255,255,0.02); border-radius: 8px; font-size: 12.5px;">
                            <span>Low Practice Risk:</span>
                            <span style="font-weight: 700; color: <?php echo $lowPracticeRisk ? '#F43F5E' : 'var(--primary-emerald)'; ?>;">
                                <?php echo $lowPracticeRisk ? 'Low Practice Risk (< 5 Focus Blocks)' : 'Optimal Practice Volume'; ?>
                            </span>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(255,255,255,0.02); border-radius: 8px; font-size: 12.5px;">
                            <span>Consistency Risk:</span>
                            <span style="font-weight: 700; color: <?php echo $consistencyRisk ? 'var(--primary-gold)' : 'var(--primary-emerald)'; ?>;">
                                <?php echo $consistencyRisk ? 'Streak Warning (< 3 Days)' : 'Strong Consistency'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Motivational & AI Strategy Callout Strip -->
            <div class="cnm-card cnm-glass-card" style="border-left: 4px solid var(--primary-gold);">
                <div style="display: flex; align-items: flex-start; gap: 14px;">
                    <div style="font-size: 26px;">⚡</div>
                    <div>
                        <h4 style="margin: 0 0 4px 0; font-size: 14.5px; font-weight: 700; color: var(--primary-gold);">AI Strategy Recommendation & High-Impact Daily Action</h4>
                        <p style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                            <?php if (!empty($dto->weaknesses)): ?>
                                Priority Action: Focus today on high-gravity weakness <strong><?php echo esc_html($dto->weaknesses[0]['topic_name']); ?></strong> to trigger a potential rank band upgrade in Phase <?php echo min(3, ceil($currentDay / 30)); ?>.
                            <?php else: ?>
                                Priority Action: Initiate a 25-minute focus session today to log study telemetry towards your Week <?php echo $currentWeek; ?> target.
                            <?php endif; ?>
                        </p>
                        <div style="font-size: 11.5px; color: var(--text-muted); font-style: italic;">
                            "Execution discipline compounds exponentially over 90 days."
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> 90-Day Blueprint Premium SaaS Layout Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-blueprint-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-blueprint-header-bar {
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

.cnm-blueprint-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-blueprint-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-blueprint-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-blueprint-header-stats {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-blueprint-chip {
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color, rgba(255,255,255,0.12));
    padding: 8px 14px;
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 110px;
    text-align: center;
}

.cnm-blueprint-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-blueprint-chip-val {
    font-size: 14px;
    font-weight: 800;
}

/* 2-Column Dashboard Layout */
.cnm-blueprint-main-layout {
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: 20px;
}

.cnm-param-box {
    padding: 12px 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.cnm-param-label {
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-param-val {
    font-size: 20px;
    font-weight: 800;
}

.cnm-param-sub {
    font-size: 11px;
    color: var(--text-secondary);
}

.cnm-blueprint-grid-3col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.cnm-blueprint-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

/* Roadmap Grid */
.cnm-blueprint-roadmap-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 16px;
}

.cnm-phase-card {
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 12px;
}

.cnm-phase-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-phase-tag {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
}

.cnm-phase-badge {
    font-size: 10px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 4px;
    text-transform: uppercase;
}

.cnm-phase-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: var(--text-primary);
}

.cnm-phase-desc {
    margin: 0;
    font-size: 12px;
    color: var(--text-secondary);
    line-height: 1.4;
}

.cnm-phase-circle-wrap {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 4px;
}

.cnm-phase-circle {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    border: 3px solid var(--primary-gold);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 800;
    color: var(--text-primary);
    background: rgba(245, 158, 11, 0.08);
}

@media (max-width: 992px) {
    .cnm-blueprint-main-layout {
        grid-template-columns: 1fr;
    }
}
</style>
