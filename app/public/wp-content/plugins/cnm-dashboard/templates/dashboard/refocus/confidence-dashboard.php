<?php
/**
 * Component: REFOCUS -> Confidence Dashboard UI Presentation Template
 * 
 * Psychological progress dashboard tracking student cognitive growth, confidence pillars,
 * subject-wise confidence shifts, radar chart, and AI confidence coaching.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$confidenceScore = (int) ($dto->confidenceScore ?? 0);
$confidenceStatus = esc_html($dto->confidenceStatus ?? 'Collecting Data');
$hasData = !empty($dto->readinessUnlocked);
$consistency = (int) ($dto->consistencyRate ?? 0);
$accuracy = $hasData ? (int) $dto->readinessScore : 0;
$testsCount = (int) ($dto->testsCount ?? 0);
?>
<div class="cnm-confidence-wrapper" id="refocusConfidenceWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-confidence-header-bar">
        <div class="cnm-confidence-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-confidence-icon-badge">📈</div>
                <div>
                    <h2 class="cnm-confidence-main-title">Confidence Dashboard</h2>
                    <p class="cnm-confidence-sub-title">Track your growth. Build confidence. Improve every day.</p>
                </div>
            </div>
        </div>

        <div class="cnm-confidence-header-telemetry">
            <select class="cnm-select" style="height: 38px; font-size: 12px; margin-right: 6px;">
                <option>Last 30 Days</option>
                <option>Last 60 Days</option>
                <option>Full 90-Day Sprint</option>
            </select>
            <div class="cnm-confidence-chip">
                <span class="cnm-confidence-chip-label">Study Streak</span>
                <span class="cnm-confidence-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) $dto->streakCount; ?> Days</span>
            </div>
            <div class="cnm-confidence-chip">
                <span class="cnm-confidence-chip-label">Rank Score Tier</span>
                <span class="cnm-confidence-chip-val" style="color: var(--primary-emerald);">
                    <?php echo $hasData ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
            <div class="cnm-confidence-chip">
                <span class="cnm-confidence-chip-label">Student Profile</span>
                <span class="cnm-confidence-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Growth Overview (5 KPI Cards Grid) -->
    <div class="cnm-confidence-kpi-grid">
        <!-- Consistency -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Consistency</span>
                    <div class="cnm-confidence-kpi-val" style="color: #06B6D4;"><?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub"><?php echo $consistency > 0 ? 'Based on recorded study days' : 'Complete a focus block or mission'; ?></span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#06B6D4" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo 113 - (113 * max(0, min(100, $consistency)) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
        </div>

        <!-- Accuracy -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Diagnostic Accuracy</span>
                    <div class="cnm-confidence-kpi-val" style="color: var(--primary-emerald);"><?php echo $hasData ? $accuracy . '%' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub"><?php echo $hasData ? 'Derived from verified assessments' : 'Log mock tests to unlock'; ?></span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="var(--primary-emerald)" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo 113 - (113 * max(0, min(100, $accuracy)) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
        </div>

        <!-- Weak Areas Fixed -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Active Weak Areas</span>
                    <div class="cnm-confidence-kpi-val" style="color: #A78BFA;"><?php echo count($dto->weaknesses) > 0 ? count($dto->weaknesses) . ' Active Gaps' : ($testsCount > 0 ? 'None Flagged' : 'No Data Yet'); ?></div>
                    <span class="cnm-confidence-kpi-sub"><?php echo $testsCount > 0 ? 'Tracked across test scores' : 'Flagged from mock tests'; ?></span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#A78BFA" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo count($dto->weaknesses) > 0 ? 56 : 113; ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
        </div>

        <!-- Mock Tests Attempted -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Mock Tests Logged</span>
                    <div class="cnm-confidence-kpi-val" style="color: #60A5FA;"><?php echo $testsCount > 0 ? $testsCount . ' Logged' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub"><?php echo $testsCount > 0 ? 'Verified test records' : 'Record a mock test to start'; ?></span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#60A5FA" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo $testsCount > 0 ? max(0, 113 - min(113, $testsCount * 15)) : 113; ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- 3-Column Main Grid Layout (Left: Confidence Score Gauge | Right: Pillars & Subject Readiness) -->
    <div class="cnm-confidence-main-grid" style="margin-top: 20px;">
        
        <!-- 3. Confidence Score Panel (Centerpiece Gauge Card) -->
        <div class="cnm-card cnm-glass-card cnm-confidence-gauge-card">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; width: 100%;">
                <h3 class="cnm-title-section">🧠 Overall Confidence Index</h3>
                <span class="cnm-label-small" style="color: #06B6D4;">Verified Signal</span>
            </div>

            <!-- Circular Gauge Ring -->
            <div class="cnm-gauge-container" style="margin-top: 20px;">
                <svg width="220" height="220" viewBox="0 0 220 220">
                    <circle stroke="rgba(255, 255, 255, 0.06)" stroke-width="14" fill="transparent" r="90" cx="110" cy="110" />
                    <circle stroke="url(#cyanGrad)" stroke-width="14" fill="transparent" r="90" cx="110" cy="110" stroke-dasharray="565" stroke-dashoffset="<?php echo 565 - (565 * max(0, min(100, $confidenceScore)) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;" />
                    <defs>
                        <linearGradient id="cyanGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#06B6D4" />
                            <stop offset="100%" stop-color="#10B981" />
                        </linearGradient>
                    </defs>
                </svg>
                <div class="cnm-gauge-inner">
                    <div style="font-size: 42px; font-weight: 800; color: var(--text-primary); line-height: 1;"><?php echo $confidenceScore > 0 ? $confidenceScore . '%' : '0%'; ?></div>
                    <div style="font-size: 12px; font-weight: 700; color: #06B6D4; margin-top: 6px; text-transform: uppercase; letter-spacing: 0.5px;"><?php echo esc_html((string) $confidenceStatus); ?></div>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: center; width: 100%;">
                <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.4; margin: 0;">
                    <?php echo $confidenceScore > 0
                        ? 'Computed from your recorded mock test accuracy, consistency ratio, and weakness resolution.'
                        : 'Log verified mock tests and study blocks to calibrate your confidence index.'; ?>
                </p>
            </div>
        </div>

        <!-- RIGHT SECTION: Subject Confidence & Honest Evidence -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            
            <!-- 4. Subject-wise Confidence Table -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📚 Subject-wise Readiness</h3>
                    <span class="cnm-label-small cnm-badge-gold">Diagnostic Balance</span>
                </div>

                <?php
                $phyScore = $dto->subjectReadiness['physics'] ?? null;
                $chemScore = $showBio ? ($dto->subjectReadiness['biology'] ?? null) : ($dto->subjectReadiness['chemistry'] ?? null);
                $thirdSubScore = $showBio ? ($dto->subjectReadiness['chemistry'] ?? null) : ($dto->subjectReadiness['mathematics'] ?? null);
                $subjRows = [
                    ['cls' => 'tag-physics',   'label' => 'Physics',                         'val' => $phyScore,      'color' => '#60A5FA'],
                    ['cls' => 'tag-chemistry', 'label' => $showBio ? 'Biology' : 'Chemistry',  'val' => $chemScore,     'color' => '#34D399'],
                    ['cls' => 'tag-math',      'label' => $showBio ? 'Chemistry' : 'Mathematics', 'val' => $thirdSubScore, 'color' => '#A78BFA'],
                ];
                ?>
                <div style="overflow-x: auto; margin-top: 14px;">
                    <table class="cnm-confidence-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Readiness</th>
                                <th>Progress Bar</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjRows as $sr):
                                $sVal = $sr['val'] !== null ? max(0, min(100, (float) $sr['val'])) : null;
                            ?>
                            <tr>
                                <td><span class="cnm-legend-item <?php echo esc_attr($sr['cls']); ?>"><?php echo esc_html($sr['label']); ?></span></td>
                                <td><strong style="color: <?php echo esc_attr($sr['color']); ?>;"><?php echo $sVal !== null ? esc_html(round($sVal) . '%') : 'No Data Yet'; ?></strong></td>
                                <td style="width: 160px;">
                                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo $sVal !== null ? esc_attr((string) round($sVal)) : '0'; ?>%; height: 100%; background: <?php echo esc_attr($sr['color']); ?>;"></div>
                                    </div>
                                </td>
                                <td><span class="cnm-label-small"><?php echo $sVal !== null ? ($sVal >= 75 ? 'Strong' : ($sVal >= 50 ? 'Developing' : 'Needs Focus')) : 'Not Assessed'; ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. Verified Signal Pillars & 6. Next Steps (2-Col Grid) -->
            <div class="cnm-confidence-grid-2col">
                
                <!-- 5. Verified Signal Pillars -->
                <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                    <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <h3 class="cnm-title-section">🕸️ Verified Signal Breakdown</h3>
                        <span class="cnm-label-small cnm-badge-purple">Live Signals</span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                        <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                            <span>Study Consistency</span>
                            <strong style="color: var(--primary-emerald);"><?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                            <span>Exam Accuracy</span>
                            <strong style="color: var(--primary-emerald);"><?php echo $hasData ? $accuracy . '%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                            <span>Mock Tests Logged</span>
                            <strong style="color: #60A5FA;"><?php echo $testsCount > 0 ? $testsCount . ' Logged' : '0 Logged'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                            <span>Study Streak</span>
                            <strong style="color: var(--primary-gold);"><?php echo (int) $dto->streakCount; ?> Days</strong>
                        </div>
                    </div>
                </div>

                <!-- 6. How Confidence Is Earned -->
                <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                    <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <h3 class="cnm-title-section">🚀 How Confidence Builds</h3>
                        <span class="cnm-label-small" style="color: var(--primary-emerald);">Evidence Path</span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px; font-size: 12.5px; color: var(--text-secondary); line-height: 1.45;">
                        <?php if (!$hasData && $testsCount === 0): ?>
                        <p style="margin: 0;">No subject readiness shifts recorded yet. Complete mock tests in RISE or practice checkpoints in REINFORCE to populate real subject scores and trend deltas.</p>
                        <?php else: ?>
                        <p style="margin: 0;">Your subject bars reflect verified test scores and readiness assessments across <?php echo (int) $testsCount; ?> recorded test(s).</p>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- 7. Areas to Focus Sidebar & 8. Weekly Confidence Trend Row -->
    <div class="cnm-confidence-grid-2col" style="margin-top: 20px;">
        
        <!-- 7. Areas to Focus (Top Confidence Gaps Card) -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🎯 Top Areas to Rebuild Confidence</h3>
                <span class="cnm-label-small" style="color: #EF4444;">Priority Focus</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <?php if (empty($dto->weaknesses)): ?>
                <div style="padding: 20px; text-align: center; color: var(--text-muted); font-size: 12.5px;">
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Critical Confidence Gaps</p>
                    <p style="margin: 4px 0 0 0;">All subject nodes operating with high cognitive readiness.</p>
                </div>
                <?php else: ?>
                    <?php foreach ($dto->weaknesses as $w): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(239,68,68,0.05); border: 1px solid rgba(239,68,68,0.2); border-radius: 8px;">
                        <span style="font-size: 13px; font-weight: 600; color: var(--text-primary);"><?php echo esc_html($w['topic_name']); ?></span>
                        <span style="font-size: 12px; font-weight: 700; color: #EF4444;"><?php echo (int) $w['score']; ?>% Score</span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- 8. Weekly Confidence Trend (8 Weeks Bar/Line Chart) -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📈 8-Week Confidence Progression Trend</h3>
                <span class="cnm-label-small cnm-badge-gold">Trajectory</span>
            </div>

            <div style="margin-top: 16px;">
                <div style="padding: 32px; text-align: center; color: var(--text-muted); font-size: 13px;">
                    <div style="font-size: 32px; margin-bottom: 8px;">📉</div>
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);"><?php echo $hasData ? 'Confidence Score: ' . $confidenceScore . '%' : 'No 8-Week Confidence Trend Recorded Yet'; ?></p>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px;">Weekly confidence snapshots accumulate as you complete weekly reviews and verified mock tests.</p>
                </div>
            </div>
        </div>

    </div>

    <!-- 9. AI Confidence Insight & Today's Recommendation -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 24px; border-left: 4px solid #06B6D4;">
        <div style="display: flex; align-items: flex-start; gap: 16px;">
            <div style="font-size: 28px;">🧠</div>
            <div>
                <h4 style="margin: 0 0 4px 0; font-size: 16px; font-weight: 800; color: #06B6D4;">AI Confidence & Psychological Growth Insight</h4>
                <p style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                    <?php if ($hasData): ?>
                        Your confidence index is at <strong><?php echo (int) $confidenceScore; ?>%</strong> (<?php echo esc_html((string) $confidenceStatus); ?>). Continue logging verified mocks and focus blocks to strengthen subject readiness.
                    <?php else: ?>
                        Complete verified diagnostic tests and focus sessions to unlock personalized confidence readiness insights.
                    <?php endif; ?>
                </p>
                <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary);">
                    ⚡ Today's Coaching Advice: Execute a 25-minute focus session targeting your highest-gravity weakness node to lock in today's confidence gain.
                </div>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Confidence Dashboard Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-confidence-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-confidence-header-bar {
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

.cnm-confidence-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(6, 182, 212, 0.12);
    border: 1px solid rgba(6, 182, 212, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-confidence-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-confidence-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-confidence-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-confidence-chip {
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

.cnm-confidence-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-confidence-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 2. KPI Grid (5 Cards with Mini Rings & Sparklines) */
.cnm-confidence-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
}

.cnm-confidence-kpi-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 18px;
    backdrop-filter: blur(10px);
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.cnm-confidence-kpi-label {
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-confidence-kpi-val {
    font-size: 20px;
    font-weight: 800;
    margin-top: 2px;
}

.cnm-confidence-kpi-sub {
    font-size: 10.5px;
    color: var(--text-secondary);
}

.cnm-sparkline {
    display: flex;
    align-items: flex-end;
    gap: 4px;
    height: 18px;
    width: 100%;
}

.cnm-confidence-main-grid {
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: 20px;
}

.cnm-confidence-gauge-card {
    padding: 24px;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}

.cnm-gauge-container {
    position: relative;
    width: 220px;
    height: 220px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.cnm-gauge-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-confidence-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
}

/* Tables */
.cnm-confidence-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}

.cnm-confidence-table th {
    padding: 12px 14px;
    text-align: left;
    background: rgba(255,255,255,0.02);
    border-bottom: 1px solid var(--border-color);
    color: var(--text-secondary);
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.cnm-confidence-table td {
    padding: 14px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    color: var(--text-primary);
}

@media (max-width: 1050px) {
    .cnm-confidence-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>
