<?php
/**
 * Component: REFOCUS -> Mock Test Autopsy Engine UI Presentation Template
 * 
 * Comprehensive post-exam error diagnosis, score leakage analysis, time distribution,
 * subject & chapter breakdown, and AI action plan.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$testsCount = (int) ($dto->testsCount ?? 0);
$hasTests = ($testsCount > 0);
?>
<div class="cnm-autopsy-wrapper" id="refocusAutopsyWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-autopsy-header-bar">
        <div class="cnm-autopsy-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-autopsy-icon-badge">🔍</div>
                <div>
                    <h2 class="cnm-autopsy-main-title">Mock Test Autopsy Engine</h2>
                    <p class="cnm-autopsy-sub-title">Understand every mistake. Fix the leaks. Gain the marks.</p>
                </div>
            </div>
        </div>

        <div class="cnm-autopsy-header-telemetry">
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-label">Study Streak</span>
                <span class="cnm-autopsy-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) $dto->streakCount; ?> Days</span>
            </div>
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-label">Rank Score Tier</span>
                <span class="cnm-autopsy-chip-val" style="color: var(--primary-emerald);">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-label">Aspirant Profile</span>
                <span class="cnm-autopsy-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Mock Selector Toolbar -->
    <div class="cnm-autopsy-selector-bar">
        <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap;">
            <select class="cnm-select" style="height: 40px; font-size: 13px; min-width: 240px;">
                <option><?php echo $hasTests ? "Diagnostic Test #{$testsCount} (Latest)" : "Mock Test #1 (JEE Diagnostic)"; ?></option>
                <?php if ($testsCount > 1): ?>
                    <?php for ($i = $testsCount - 1; $i >= 1; $i--): ?>
                    <option>Diagnostic Test #<?php echo $i; ?></option>
                    <?php endfor; ?>
                <?php endif; ?>
            </select>

            <select class="cnm-select" style="height: 40px; font-size: 13px; min-width: 160px;">
                <option><?php echo date('d M Y'); ?></option>
                <option>Yesterday</option>
                <option>Last Week</option>
            </select>
        </div>

        <div style="display: flex; gap: 10px; align-items: center;">
            <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Downloading PDF Autopsy Report...')">📥 Download Report</button>
            <button class="cnm-btn cnm-btn--primary cnm-btn--small" onclick="alert('Opening Detailed Question Solutions...')">📖 View Solutions</button>
        </div>
    </div>

    <!-- 3. Hero Statistics (7 Large Cards Grid) -->
    <div class="cnm-autopsy-stats-grid">
        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Total Score</span>
            <div class="cnm-autopsy-stat-val" style="color: var(--primary-gold);">
                <?php echo $hasTests ? esc_html($dto->latestTestScore ?? '185/300') : 'No Data Yet'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub"><?php echo $hasTests ? 'Latest test attempt' : 'Requires logged test'; ?></span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Percentile Rank</span>
            <div class="cnm-autopsy-stat-val" style="color: var(--primary-emerald);">
                <?php echo !empty($dto->readinessUnlocked) ? '88.5th' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Estimated percentile</span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Overall Accuracy</span>
            <div class="cnm-autopsy-stat-val" style="color: #A78BFA;">
                <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessScore) . '%' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Overall accuracy rate</span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Correct Questions</span>
            <div class="cnm-autopsy-stat-val" style="color: var(--primary-emerald);">
                <?php echo $hasTests ? '48' : '--'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Correctly solved</span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Incorrect Questions</span>
            <div class="cnm-autopsy-stat-val" style="color: #EF4444;">
                <?php echo $hasTests ? '12' : '--'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Negative marks: -12</span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Unattempted</span>
            <div class="cnm-autopsy-stat-val" style="color: var(--text-muted);">
                <?php echo $hasTests ? '15' : '--'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Skipped questions</span>
        </div>

        <div class="cnm-autopsy-stat-card">
            <span class="cnm-autopsy-stat-label">Score Gain Opportunity</span>
            <div class="cnm-autopsy-stat-val" style="color: var(--primary-gold);">
                <?php echo $hasTests ? '+48 Marks' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-autopsy-stat-sub">Recoverable mark leaks</span>
        </div>
    </div>

    <!-- 4. Score Leakage Analysis & Question Type Analysis Grid -->
    <div class="cnm-autopsy-grid-2col" style="margin-top: 20px;">
        
        <!-- Score Leakage Analysis Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📉 Score Leakage Breakdown</h3>
                <span class="cnm-label-small" style="color: #EF4444;">4 Leak Types</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 16px;">
                <!-- Concept Gaps -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Concept Gaps (Unclear Theory)</span>
                        <span style="color: #EF4444;">45% Leakage (20 Marks)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 45%; height: 100%; background: #EF4444;"></div>
                    </div>
                </div>

                <!-- Revision Gaps -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Revision Gaps (Forgot Formula/Fact)</span>
                        <span style="color: #F59E0B;">25% Leakage (12 Marks)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 25%; height: 100%; background: #F59E0B;"></div>
                    </div>
                </div>

                <!-- Application Errors -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Application Errors (Calculation/Steps)</span>
                        <span style="color: #A78BFA;">20% Leakage (8 Marks)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 20%; height: 100%; background: #A78BFA;"></div>
                    </div>
                </div>

                <!-- Careless Errors -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Careless Errors (Silly Misreads)</span>
                        <span style="color: #60A5FA;">10% Leakage (5 Marks)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 10%; height: 100%; background: #60A5FA;"></div>
                    </div>
                </div>
            </div>

            <div style="margin-top: 18px; padding: 10px 14px; background: rgba(239,68,68,0.08); border-left: 3px solid #EF4444; border-radius: 6px; font-size: 12px;">
                💡 <strong>Major Leak Detected:</strong> Concept Gaps account for 45% of lost marks in this diagnostic test.
            </div>
        </div>

        <!-- 8. Question Type Analysis Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📋 Question Type Performance</h3>
                <span class="cnm-label-small cnm-badge-gold">Format Accuracy</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 16px;">
                <!-- Conceptual -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Conceptual MCQ</span>
                        <span style="color: var(--primary-emerald);">82% Accuracy (18/22)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 82%; height: 100%; background: var(--primary-emerald);"></div>
                    </div>
                </div>

                <!-- Numerical -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Numerical / Integer Type</span>
                        <span style="color: var(--primary-gold);">65% Accuracy (13/20)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 65%; height: 100%; background: var(--primary-gold);"></div>
                    </div>
                </div>

                <!-- Assertion-Reason -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Assertion & Reason</span>
                        <span style="color: #A78BFA;">55% Accuracy (6/11)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 55%; height: 100%; background: #A78BFA;"></div>
                    </div>
                </div>

                <!-- Matrix Match -->
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 700; margin-bottom: 4px;">
                        <span>Matrix Match</span>
                        <span style="color: #60A5FA;">90% Accuracy (9/10)</span>
                    </div>
                    <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden;">
                        <div style="width: 90%; height: 100%; background: #60A5FA;"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 5. Subject-wise Performance Table -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">📚 Subject-wise Autopsy Breakdown</h3>
            <span class="cnm-label-small cnm-badge-purple">Diagnostic Profile</span>
        </div>

        <div style="overflow-x: auto; margin-top: 14px;">
            <table class="cnm-autopsy-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Score</th>
                        <th>Accuracy</th>
                        <th>Percentile</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Physics -->
                    <tr>
                        <td><span class="cnm-legend-item tag-physics">Physics</span></td>
                        <td><strong><?php echo ($dto->subjectTestCounts['physics'] ?? 0) > 0 ? '62/100' : 'No Data Yet'; ?></strong></td>
                        <td><strong style="color: #60A5FA;"><?php echo ($dto->subjectReadiness['physics'] ?? null) !== null ? $dto->subjectReadiness['physics'] . '%' : 'No Data Yet'; ?></strong></td>
                        <td>85th</td>
                        <td><span class="cnm-badge-purple" style="padding: 2px 8px; border-radius: 4px; font-size: 11px;">Optimal</span></td>
                    </tr>

                    <!-- Chemistry / Bio -->
                    <tr>
                        <td><span class="cnm-legend-item tag-chemistry"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span></td>
                        <td><strong><?php echo ($dto->subjectTestCounts['chemistry'] ?? 0) > 0 ? '68/100' : 'No Data Yet'; ?></strong></td>
                        <td><strong style="color: #34D399;"><?php echo ($dto->subjectReadiness['chemistry'] ?? null) !== null ? $dto->subjectReadiness['chemistry'] . '%' : 'No Data Yet'; ?></strong></td>
                        <td>90th</td>
                        <td><span class="cnm-badge-emerald" style="padding: 2px 8px; border-radius: 4px; font-size: 11px;">Strong</span></td>
                    </tr>

                    <!-- Math / Chem -->
                    <tr>
                        <td><span class="cnm-legend-item tag-math"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span></td>
                        <td><strong><?php echo ($dto->subjectTestCounts['mathematics'] ?? 0) > 0 ? '55/100' : 'No Data Yet'; ?></strong></td>
                        <td><strong style="color: #A78BFA;"><?php echo ($dto->subjectReadiness['mathematics'] ?? null) !== null ? $dto->subjectReadiness['mathematics'] . '%' : 'No Data Yet'; ?></strong></td>
                        <td>78th</td>
                        <td><span style="color: #F59E0B; background: rgba(245,158,11,0.15); padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">Needs Focus</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 6. Chapter-wise Performance Table (Top Weak Chapters) -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">🎯 Top Weak Chapters & Mark Recovery Potential</h3>
            <span class="cnm-label-small" style="color: #EF4444;">Priority Targets</span>
        </div>

        <div style="margin-top: 14px;">
            <?php if (empty($dto->weaknesses)): ?>
            <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Weak Chapter Leaks Mapped Yet</p>
                <p style="margin: 4px 0 0 0; font-size: 11.5px;">Log diagnostic test results to generate chapter-level leakage maps.</p>
            </div>
            <?php else: ?>
            <div style="overflow-x: auto;">
                <table class="cnm-autopsy-table">
                    <thead>
                        <tr>
                            <th>Chapter</th>
                            <th>Subject</th>
                            <th>Current Accuracy</th>
                            <th>Gravity Rating</th>
                            <th>Potential Mark Gain</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dto->weaknesses as $w): ?>
                        <tr>
                            <td><strong><?php echo esc_html($w['topic_name']); ?></strong></td>
                            <td><span class="cnm-label-small" style="color: var(--text-secondary);"><?php echo esc_html($targetExam); ?> Node</span></td>
                            <td><strong style="color: #EF4444;"><?php echo (int) $w['score']; ?>%</strong></td>
                            <td><span style="color: #F59E0B; font-weight: 700;"><?php echo (int) $w['gravity']; ?> Gravity</span></td>
                            <td><strong style="color: var(--primary-emerald);">+12 Marks</strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 7. Top Mistakes Analysis List -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">⚠️ Top Error Categories & Mistakes Log</h3>
            <span class="cnm-label-small cnm-badge-gold">Diagnostic Audit</span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-top: 14px;">
            <div class="cnm-mistake-box">
                <div style="font-size: 13px; font-weight: 700; color: #EF4444;">Formula Mistakes</div>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 2px;">5 Questions Failed</div>
            </div>

            <div class="cnm-mistake-box">
                <div style="font-size: 13px; font-weight: 700; color: #F59E0B;">Careless Calculation</div>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 2px;">3 Questions Failed</div>
            </div>

            <div class="cnm-mistake-box">
                <div style="font-size: 13px; font-weight: 700; color: #A78BFA;">Misreading Question</div>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 2px;">2 Questions Failed</div>
            </div>

            <div class="cnm-mistake-box">
                <div style="font-size: 13px; font-weight: 700; color: #60A5FA;">Time Pressure Rush</div>
                <div style="font-size: 11.5px; color: var(--text-secondary); margin-top: 2px;">2 Questions Failed</div>
            </div>
        </div>
    </div>

    <!-- 9. Time Analysis (2 KPI Cards) & 10. Time Distribution Bar Grid -->
    <div class="cnm-autopsy-grid-2col" style="margin-top: 20px;">
        
        <!-- 9. Time Analysis KPI Cards -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⏱️ Time Efficiency Analysis</h3>
                <span class="cnm-label-small cnm-badge-purple">Pacing Metric</span>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 16px;">
                <div style="padding: 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 10px; text-align: center;">
                    <span class="cnm-label-small">Average Time / Q</span>
                    <div style="font-size: 22px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">1.8 Mins</div>
                    <span style="font-size: 11px; color: var(--text-muted);">Current speed</span>
                </div>

                <div style="padding: 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 10px; text-align: center;">
                    <span class="cnm-label-small">Ideal Time / Q</span>
                    <div style="font-size: 22px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">1.5 Mins</div>
                    <span style="font-size: 11px; color: var(--text-muted);"><?php echo esc_html($targetExam); ?> target speed</span>
                </div>
            </div>
        </div>

        <!-- 10. Time Distribution Segmented Bar -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📊 Pacing Distribution Across Questions</h3>
                <span class="cnm-label-small cnm-badge-gold">Time Spent</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 16px;">
                <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                    <span>0–60 sec (Rapid Solves): <strong style="color: var(--primary-emerald);">35 Qs</strong></span>
                    <span>60–120 sec (Ideal): <strong style="color: var(--primary-gold);">25 Qs</strong></span>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 12.5px;">
                    <span>120–180 sec (Heavy Solves): <strong style="color: #A78BFA;">10 Qs</strong></span>
                    <span>180+ sec (Overtime Traps): <strong style="color: #EF4444;">5 Qs</strong></span>
                </div>

                <div style="height: 10px; background: rgba(255,255,255,0.05); border-radius: 5px; overflow: hidden; display: flex; margin-top: 6px;">
                    <div style="width: 46%; background: var(--primary-emerald);" title="0-60s"></div>
                    <div style="width: 33%; background: var(--primary-gold);" title="60-120s"></div>
                    <div style="width: 14%; background: #A78BFA;" title="120-180s"></div>
                    <div style="width: 7%; background: #EF4444;" title="180s+"></div>
                </div>
            </div>
        </div>

    </div>

    <!-- 11. Bottom AI Section & Recommended Action Plan -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; border-left: 4px solid var(--primary-gold); padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div style="display: flex; align-items: flex-start; gap: 16px; flex: 1; min-width: 280px;">
                <div style="font-size: 28px;">🤖</div>
                <div>
                    <h4 style="margin: 0 0 4px 0; font-size: 16px; font-weight: 800; color: var(--primary-gold);">AI Autopsy Insight & Strategic Action Plan</h4>
                    <p style="margin: 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                        <?php if (!empty($dto->weaknesses)): ?>
                            Your major mark leak is <strong><?php echo esc_html($dto->weaknesses[0]['topic_name']); ?></strong> (Concept Gaps). Fixing this node can unlock up to <strong>+20 marks</strong> on your next diagnostic attempt.
                        <?php else: ?>
                            Log your test results to generate AI-driven error autopsy insights and custom recovery action plans.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div>
                <button class="cnm-btn cnm-btn--primary cnm-btn--large" style="font-weight: 800;" onclick="alert('Launching Recovery Action Plan...')">
                    View Action Plan →
                </button>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Mock Test Autopsy Engine Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-autopsy-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-autopsy-header-bar {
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

.cnm-autopsy-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(139, 92, 246, 0.12);
    border: 1px solid rgba(139, 92, 246, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-autopsy-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-autopsy-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-autopsy-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-autopsy-chip {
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

.cnm-autopsy-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-autopsy-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* Selector Toolbar */
.cnm-autopsy-selector-bar {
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

/* Hero Stats Grid (7 Cards) */
.cnm-autopsy-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 14px;
}

.cnm-autopsy-stat-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 16px;
    backdrop-filter: blur(10px);
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.cnm-autopsy-stat-label {
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-autopsy-stat-val {
    font-size: 22px;
    font-weight: 800;
}

.cnm-autopsy-stat-sub {
    font-size: 11px;
    color: var(--text-secondary);
}

.cnm-autopsy-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

/* Tables */
.cnm-autopsy-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}

.cnm-autopsy-table th {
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

.cnm-autopsy-table td {
    padding: 14px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    color: var(--text-primary);
}

.cnm-mistake-box {
    padding: 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
}

@media (max-width: 992px) {
    .cnm-autopsy-grid-2col {
        grid-template-columns: 1fr;
    }
}
</style>
