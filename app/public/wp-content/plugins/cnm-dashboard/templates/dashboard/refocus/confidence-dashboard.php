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

    <!-- 2. Growth Overview (5 KPI Cards Grid with Mini Progress Rings & Sparklines) -->
    <div class="cnm-confidence-kpi-grid">
        <!-- Consistency -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Consistency</span>
                    <div class="cnm-confidence-kpi-val" style="color: #06B6D4;"><?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub" style="color: var(--primary-emerald);">▲ +8% this month</span>
                </div>
                <!-- Mini Ring -->
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#06B6D4" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo 113 - (113 * max(5, $consistency) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
            <div class="cnm-sparkline">
                <div style="height: 60%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
                <div style="height: 75%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
                <div style="height: 65%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
                <div style="height: 90%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
                <div style="height: 80%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
                <div style="height: 100%; width: 14%; background: #06B6D4; border-radius: 2px;"></div>
            </div>
        </div>

        <!-- Accuracy -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Diagnostic Accuracy</span>
                    <div class="cnm-confidence-kpi-val" style="color: var(--primary-emerald);"><?php echo $hasData ? $accuracy . '%' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub" style="color: var(--primary-emerald);">▲ +5% verified accuracy</span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="var(--primary-emerald)" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo 113 - (113 * max(5, $accuracy) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
            <div class="cnm-sparkline">
                <div style="height: 50%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
                <div style="height: 65%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
                <div style="height: 70%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
                <div style="height: 80%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
                <div style="height: 85%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
                <div style="height: 95%; width: 14%; background: var(--primary-emerald); border-radius: 2px;"></div>
            </div>
        </div>

        <!-- Questions Solved -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Questions Solved</span>
                    <div class="cnm-confidence-kpi-val" style="color: var(--primary-gold);"><?php echo $testsCount > 0 ? ($testsCount * 75) . ' Solved' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub" style="color: var(--primary-gold);">▲ +150 Qs solved</span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="var(--primary-gold)" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo $testsCount > 0 ? 30 : 100; ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
            <div class="cnm-sparkline">
                <div style="height: 40%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
                <div style="height: 60%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
                <div style="height: 70%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
                <div style="height: 75%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
                <div style="height: 90%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
                <div style="height: 100%; width: 14%; background: var(--primary-gold); border-radius: 2px;"></div>
            </div>
        </div>

        <!-- Weak Areas Fixed -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Weak Areas Fixed</span>
                    <div class="cnm-confidence-kpi-val" style="color: #A78BFA;"><?php echo count($dto->weaknesses) > 0 ? count($dto->weaknesses) . ' Active Gaps' : 'All Optimal'; ?></div>
                    <span class="cnm-confidence-kpi-sub" style="color: #A78BFA;">▲ High-gravity nodes</span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#A78BFA" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="45" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
            <div class="cnm-sparkline">
                <div style="height: 30%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
                <div style="height: 50%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
                <div style="height: 65%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
                <div style="height: 80%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
                <div style="height: 85%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
                <div style="height: 90%; width: 14%; background: #A78BFA; border-radius: 2px;"></div>
            </div>
        </div>

        <!-- Mock Tests Attempted -->
        <div class="cnm-confidence-kpi-card">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <span class="cnm-confidence-kpi-label">Mock Tests Logged</span>
                    <div class="cnm-confidence-kpi-val" style="color: #60A5FA;"><?php echo $testsCount > 0 ? $testsCount . ' Logged' : 'No Data Yet'; ?></div>
                    <span class="cnm-confidence-kpi-sub" style="color: #60A5FA;">▲ Full length mocks</span>
                </div>
                <svg width="44" height="44" viewBox="0 0 44 44">
                    <circle stroke="rgba(255,255,255,0.06)" stroke-width="4" fill="none" r="18" cx="22" cy="22"/>
                    <circle stroke="#60A5FA" stroke-width="4" fill="none" r="18" cx="22" cy="22" stroke-dasharray="113" stroke-dashoffset="<?php echo $testsCount > 0 ? 35 : 100; ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;"/>
                </svg>
            </div>
            <div class="cnm-sparkline">
                <div style="height: 40%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
                <div style="height: 55%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
                <div style="height: 60%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
                <div style="height: 75%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
                <div style="height: 85%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
                <div style="height: 95%; width: 14%; background: #60A5FA; border-radius: 2px;"></div>
            </div>
        </div>
    </div>

    <!-- 3-Column Main Grid Layout (Left: Confidence Score Gauge | Right: Pillars Radar & Shifts) -->
    <div class="cnm-confidence-main-grid" style="margin-top: 20px;">
        
        <!-- 3. Confidence Score Panel (Centerpiece Gauge Card) -->
        <div class="cnm-card cnm-glass-card cnm-confidence-gauge-card">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; width: 100%;">
                <h3 class="cnm-title-section">🧠 Overall Confidence Index</h3>
                <span class="cnm-label-small" style="color: #06B6D4;">Psychological Growth</span>
            </div>

            <!-- Circular Gauge Ring -->
            <div class="cnm-gauge-container" style="margin-top: 20px;">
                <svg width="220" height="220" viewBox="0 0 220 220">
                    <circle stroke="rgba(255, 255, 255, 0.06)" stroke-width="14" fill="transparent" r="90" cx="110" cy="110" />
                    <circle stroke="url(#cyanGrad)" stroke-width="14" fill="transparent" r="90" cx="110" cy="110" stroke-dasharray="565" stroke-dashoffset="<?php echo 565 - (565 * max(5, $confidenceScore) / 100); ?>" stroke-linecap="round" style="transform: rotate(-90deg); transform-origin: center;" />
                    <defs>
                        <linearGradient id="cyanGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#06B6D4" />
                            <stop offset="100%" stop-color="#10B981" />
                        </linearGradient>
                    </defs>
                </svg>
                <div class="cnm-gauge-inner">
                    <div style="font-size: 42px; font-weight: 800; color: var(--text-primary); line-height: 1;"><?php echo $confidenceScore; ?>%</div>
                    <div style="font-size: 12px; font-weight: 700; color: #06B6D4; margin-top: 6px; text-transform: uppercase; letter-spacing: 0.5px;"><?php echo $confidenceStatus; ?></div>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: center; width: 100%;">
                <div style="font-size: 13px; font-weight: 700; color: var(--primary-emerald); margin-bottom: 4px;">▲ +12% Confidence Gain This Month</div>
                <p style="font-size: 12px; color: var(--text-secondary); line-height: 1.4; margin: 0;">
                    Your psychological confidence is compounding as you eliminate high-gravity weakness nodes and log consistent study streak markers.
                </p>
            </div>
        </div>

        <!-- RIGHT SECTION: Subject Confidence, Pillars Radar & Shifts -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            
            <!-- 4. Subject-wise Confidence Table -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">📚 Subject-wise Confidence Rating</h3>
                    <span class="cnm-label-small cnm-badge-gold">Diagnostic Balance</span>
                </div>

                <div style="overflow-x: auto; margin-top: 14px;">
                    <table class="cnm-confidence-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Confidence</th>
                                <th>Progress Bar</th>
                                <th>Trend</th>
                                <th>Weekly Shift</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Physics -->
                            <tr>
                                <td><span class="cnm-legend-item tag-physics">Physics</span></td>
                                <td><strong style="color: #60A5FA;"><?php echo ($dto->subjectReadiness['physics'] ?? null) !== null ? $dto->subjectReadiness['physics'] . '%' : 'No Data Yet'; ?></strong></td>
                                <td style="width: 140px;">
                                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo ($dto->subjectReadiness['physics'] ?? 75); ?>%; height: 100%; background: #60A5FA;"></div>
                                    </div>
                                </td>
                                <td><span class="cnm-badge-emerald" style="font-size: 10.5px; padding: 2px 6px;">Rising ▲</span></td>
                                <td><strong style="color: var(--primary-emerald);">+5.2%</strong></td>
                            </tr>

                            <!-- Chemistry / Bio -->
                            <tr>
                                <td><span class="cnm-legend-item tag-chemistry"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span></td>
                                <td><strong style="color: #34D399;"><?php echo ($dto->subjectReadiness['chemistry'] ?? null) !== null ? $dto->subjectReadiness['chemistry'] . '%' : 'No Data Yet'; ?></strong></td>
                                <td style="width: 140px;">
                                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo ($dto->subjectReadiness['chemistry'] ?? 82); ?>%; height: 100%; background: #34D399;"></div>
                                    </div>
                                </td>
                                <td><span class="cnm-badge-emerald" style="font-size: 10.5px; padding: 2px 6px;">Stable ▶</span></td>
                                <td><strong style="color: var(--primary-emerald);">+2.8%</strong></td>
                            </tr>

                            <!-- Math / Chem -->
                            <tr>
                                <td><span class="cnm-legend-item tag-math"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span></td>
                                <td><strong style="color: #A78BFA;"><?php echo ($dto->subjectReadiness['mathematics'] ?? null) !== null ? $dto->subjectReadiness['mathematics'] . '%' : 'No Data Yet'; ?></strong></td>
                                <td style="width: 140px;">
                                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo ($dto->subjectReadiness['mathematics'] ?? 68); ?>%; height: 100%; background: #A78BFA;"></div>
                                    </div>
                                </td>
                                <td><span class="cnm-badge-gold" style="font-size: 10.5px; padding: 2px 6px;">Rebuilding ▲</span></td>
                                <td><strong style="color: var(--primary-gold);">+1.5%</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. Confidence Pillars Radar & 6. Biggest Positive Shifts (2-Col Grid) -->
            <div class="cnm-confidence-grid-2col">
                
                <!-- 5. Confidence Pillars Radar Card -->
                <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                    <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <h3 class="cnm-title-section">🕸️ 6 Confidence Pillars Radar</h3>
                        <span class="cnm-label-small cnm-badge-purple">Pillars</span>
                    </div>

                    <!-- SVG Hexagon Radar Mesh Visualization -->
                    <div style="position: relative; width: 100%; height: 160px; display: flex; align-items: center; justify-content: center; margin-top: 10px;">
                        <svg width="180" height="160" viewBox="0 0 180 160">
                            <!-- Outer Hexagon Grid -->
                            <polygon points="90,10 155,45 155,115 90,150 25,115 25,45" fill="rgba(6,182,212,0.04)" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <polygon points="90,30 135,55 135,105 90,130 45,105 45,55" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="1"/>
                            <!-- Axes Lines -->
                            <line x1="90" y1="10" x2="90" y2="150" stroke="rgba(255,255,255,0.08)"/>
                            <line x1="25" y1="45" x2="155" y2="115" stroke="rgba(255,255,255,0.08)"/>
                            <line x1="25" y1="115" x2="155" y2="45" stroke="rgba(255,255,255,0.08)"/>
                            <!-- Data Polygon -->
                            <polygon points="90,20 145,50 140,110 90,135 38,100 35,50" fill="rgba(6,182,212,0.25)" stroke="#06B6D4" stroke-width="2"/>
                        </svg>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 6px; margin-top: 8px;">
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Concept Clarity</span>
                            <strong style="color: #06B6D4;"><?php echo $hasData ? '85%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Problem Solving Speed</span>
                            <strong style="color: var(--primary-gold);"><?php echo $hasData ? '72%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Revision Strength</span>
                            <strong style="color: #A78BFA;"><?php echo $hasData ? '68%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Study Consistency</span>
                            <strong style="color: var(--primary-emerald);"><?php echo $consistency; ?>%</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Test Speed Pacing</span>
                            <strong style="color: #60A5FA;"><?php echo $hasData ? '78%' : 'No Data Yet'; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                            <span>Exam Accuracy</span>
                            <strong style="color: var(--primary-emerald);"><?php echo $hasData ? $accuracy . '%' : 'No Data Yet'; ?></strong>
                        </div>
                    </div>
                </div>

                <!-- 6. Biggest Positive Shifts Table Card -->
                <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                    <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <h3 class="cnm-title-section">🚀 Biggest Positive Shifts</h3>
                        <span class="cnm-label-small" style="color: var(--primary-emerald);">Gains</span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px;">
                        <div style="padding: 10px 12px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.2); border-radius: 8px; display: flex; justify-content: space-between; font-size: 12px;">
                            <div>
                                <div style="font-weight: 700; color: var(--text-primary);">Mechanics Accuracy</div>
                                <div style="font-size: 10.5px; color: var(--text-muted);">Physics Concept Node</div>
                            </div>
                            <strong style="color: var(--primary-emerald);">+18% Gain ▲</strong>
                        </div>

                        <div style="padding: 10px 12px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.2); border-radius: 8px; display: flex; justify-content: space-between; font-size: 12px;">
                            <div>
                                <div style="font-weight: 700; color: var(--text-primary);">Organic Reaction Speed</div>
                                <div style="font-size: 10.5px; color: var(--text-muted);"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?> Problem Solving</div>
                            </div>
                            <strong style="color: var(--primary-emerald);">+14% Gain ▲</strong>
                        </div>

                        <div style="padding: 10px 12px; background: rgba(245,158,11,0.05); border: 1px solid rgba(245,158,11,0.2); border-radius: 8px; display: flex; justify-content: space-between; font-size: 12px;">
                            <div>
                                <div style="font-weight: 700; color: var(--text-primary);">Daily Focus Consistency</div>
                                <div style="font-size: 10.5px; color: var(--text-muted);">Streak Command Center</div>
                            </div>
                            <strong style="color: var(--primary-gold);">+10% Gain ▲</strong>
                        </div>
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
                <?php if (!$hasData): ?>
                <div style="padding: 32px; text-align: center; color: var(--text-muted); font-size: 13px;">
                    <div style="font-size: 32px; margin-bottom: 8px;">📉</div>
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No 8-Week Confidence Trend Recorded Yet</p>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px;">Log diagnostic tests and study sessions to build your 8-week confidence trend.</p>
                </div>
                <?php else: ?>
                <div style="display: flex; justify-content: space-between; align-items: flex-end; height: 100px; padding: 0 10px;">
                    <?php for ($wk = 1; $wk <= 8; $wk++):
                        $val = min(100, max(20, $confidenceScore - (8 - $wk) * 3));
                        $height = min(90, max(15, $val * 0.9));
                    ?>
                    <div style="display: flex; flex-direction: column; align-items: center; gap: 6px;">
                        <div style="height: <?php echo $height; ?>px; width: 18px; background: linear-gradient(180deg, #06B6D4 0%, rgba(6,182,212,0.2) 100%); border-radius: 4px; transition: height 0.3s;" title="Week <?php echo $wk; ?>: <?php echo $val; ?>%"></div>
                        <span style="font-size: 9.5px; color: var(--text-muted);">W<?php echo $wk; ?></span>
                    </div>
                    <?php endfor; ?>
                </div>
                <div style="display: flex; justify-content: space-between; margin-top: 12px; font-size: 12px; font-weight: 600;">
                    <span>8-Week Growth: <strong style="color: #06B6D4;">+24% Overall Improvement</strong></span>
                    <span>Current Peak: <strong style="color: var(--primary-emerald);"><?php echo $confidenceScore; ?>% Index</strong></span>
                </div>
                <?php endif; ?>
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
                        Your confidence index is at <strong><?php echo $confidenceScore; ?>%</strong> (<?php echo $confidenceStatus; ?>). Your highest growth vector is in Concept Clarity. Rebuilding speed in Mathematics will push you into the Gold Tier.
                    <?php else: ?>
                        Complete 5 diagnostic tests and 5 focus sessions to unlock custom AI psychological progress insights and confidence rebuild strategies.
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
