<?php
/**
 * Component: REFOCUS -> Rank Snapshot Command Center
 * 
 * Single source of truth for student performance diagnosis, rank trajectory,
 * subject readiness breakdown, and AI coaching recommendations.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$weeklyHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
?>
<div class="cnm-rank-snapshot-wrapper" id="refocusRankSnapshotWrapper">

    <!-- 1. Header & Command Center Title -->
    <div class="cnm-snapshot-header-bar">
        <div class="cnm-snapshot-title-block">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div class="cnm-snapshot-icon-badge">📊</div>
                <div>
                    <h2 class="cnm-snapshot-main-title">Rank Snapshot Command Center</h2>
                    <p class="cnm-snapshot-sub-title">Real-time performance diagnosis, rank trajectory, and actionable growth opportunities.</p>
                </div>
            </div>
        </div>

        <div style="display: flex; gap: 8px; align-items: center;">
            <span class="cnm-label-small cnm-badge-purple" style="padding: 6px 12px; border-radius: 6px;">Target: <?php echo esc_html($targetExam); ?></span>
            <span class="cnm-label-small cnm-badge-gold" style="padding: 6px 12px; border-radius: 6px;">Engine v2.0</span>
        </div>
    </div>

    <!-- 2. Hero Summary Stat Grid (5 Core Metrics) -->
    <div class="cnm-snapshot-hero-grid">
        <!-- Card 1: Rank Score Tier -->
        <div class="cnm-snapshot-card">
            <span class="cnm-snapshot-card-label">Rank Score Tier</span>
            <div class="cnm-snapshot-card-val" style="color: var(--primary-gold);">
                <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
            </div>
            <span class="cnm-snapshot-card-sub">
                <?php echo !empty($dto->readinessUnlocked) ? 'Rank Engine Verified' : 'Requires 5 tests & 5 focus sessions'; ?>
            </span>
        </div>

        <!-- Card 2: Cognitive Readiness -->
        <div class="cnm-snapshot-card">
            <span class="cnm-snapshot-card-label">Cognitive Readiness</span>
            <div class="cnm-snapshot-card-val" style="color: var(--primary-emerald);">
                <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessScore) . '%' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-snapshot-card-sub">
                <?php echo !empty($dto->readinessUnlocked) ? 'Composite score calculated' : 'Collecting telemetry evidence'; ?>
            </span>
        </div>

        <!-- Card 3: Data Confidence -->
        <div class="cnm-snapshot-card">
            <span class="cnm-snapshot-card-label">Data Confidence</span>
            <div class="cnm-snapshot-card-val" style="color: var(--primary-purple);">
                <?php echo (int) ($dto->confidenceScore ?? 0); ?>%
            </div>
            <span class="cnm-snapshot-card-sub"><?php echo esc_html($dto->confidenceStatus ?? 'Collecting Data'); ?></span>
        </div>

        <!-- Card 4: Total Rank XP -->
        <div class="cnm-snapshot-card">
            <span class="cnm-snapshot-card-label">Total Rank XP</span>
            <div class="cnm-snapshot-card-val" style="color: #A78BFA;">
                ⚡ <?php echo number_format($dto->totalXp ?? 0); ?>
            </div>
            <span class="cnm-snapshot-card-sub">Cumulative learning XP</span>
        </div>

        <!-- Card 5: Study Streak -->
        <div class="cnm-snapshot-card">
            <span class="cnm-snapshot-card-label">Study Streak</span>
            <div class="cnm-snapshot-card-val" style="color: var(--primary-gold);">
                🔥 <?php echo (int) ($dto->streakCount ?? 0); ?> Days
            </div>
            <span class="cnm-snapshot-card-sub">Active daily study streak</span>
        </div>
    </div>

    <!-- 3. Predicted Rank vs Potential Rank (2-Column Card Grid) -->
    <div class="cnm-snapshot-grid-2col">
        <!-- Current Prediction -->
        <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
            <?php if (!$dto->predictedRankUnlocked): ?>
            <div class="cnm-snapshot-lock-overlay">
                <div class="cnm-snapshot-lock-icon">🔒</div>
                <h4 style="margin: 0; font-size: 14px; font-weight: 700; color: var(--text-primary);">Predicted Rank Locked</h4>
                <p style="margin: 4px 0 0 0; font-size: 12px; color: var(--text-secondary);">Requires 7 tests, 10 focus sessions, and 14 active days.</p>
                <span class="cnm-label-small" style="margin-top: 8px; color: var(--primary-gold);">Current Progress: <?php echo esc_html($dto->testsCount); ?>/7 Tests</span>
            </div>
            <?php endif; ?>

            <div class="cnm-card-header">
                <h3 class="cnm-title-section cnm-text-gradient">Current Predicted Band</h3>
                <span class="cnm-badge-purple" style="padding: 4px 8px; font-size: 11px; border-radius: 4px;">Confidence: <?php echo esc_html($dto->predictedRankConfidence); ?></span>
            </div>

            <div style="margin-top: 12px; display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <span class="cnm-label-small">Predicted Performance Band</span>
                    <div style="font-size: 20px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">
                        <?php echo esc_html($dto->currentBand); ?>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 12px;">
                    <span class="cnm-text-body" style="font-size: 13px;">Rank Trajectory:</span>
                    <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->predictedRankTrajectory); ?></span>
                </div>
            </div>
        </div>

        <!-- Potential Rank Upgrade -->
        <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
            <?php if (!$dto->potentialRankUnlocked): ?>
            <div class="cnm-snapshot-lock-overlay">
                <div class="cnm-snapshot-lock-icon">🔒</div>
                <h4 style="margin: 0; font-size: 14px; font-weight: 700; color: var(--text-primary);">Potential Upgrade Target Locked</h4>
                <p style="margin: 4px 0 0 0; font-size: 12px; color: var(--text-secondary);">Requires 10 tests, 20 focus sessions, and 21 active days.</p>
                <span class="cnm-label-small" style="margin-top: 8px; color: var(--primary-emerald);">Current Progress: <?php echo esc_html($dto->testsCount); ?>/10 Tests</span>
            </div>
            <?php endif; ?>

            <div class="cnm-card-header">
                <h3 class="cnm-title-section cnm-text-gradient">Potential Target Band</h3>
                <span class="cnm-badge-emerald" style="padding: 4px 8px; font-size: 11px; border-radius: 4px; background: rgba(16,185,129,0.15); color: var(--primary-emerald); border: 1px solid rgba(16,185,129,0.3);">
                    Upgrade Potential
                </span>
            </div>

            <div style="margin-top: 12px; display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <span class="cnm-label-small">Target Performance Band</span>
                    <div style="font-size: 20px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">
                        <?php echo esc_html($dto->potentialBand); ?>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 12px;">
                    <span class="cnm-text-body" style="font-size: 13px;">Biggest Unlock Factor:</span>
                    <span class="cnm-label-small" style="color: var(--primary-gold);"><?php echo esc_html($dto->biggestUnlockFactor); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Performance Trend Chart Card -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px;">
        <div class="cnm-card-header">
            <h3 class="cnm-title-section">📈 Cognitive Readiness & Telemetry Trend</h3>
            <span class="cnm-label-small" style="color: var(--text-muted);">
                <?php echo !empty($dto->readinessUnlocked) ? 'Live Historical Stream' : 'Requires Telemetry Evidence'; ?>
            </span>
        </div>
        
        <?php if (!$dto->telemetryExists): ?>
        <div style="padding: 32px; text-align: center; color: var(--text-muted);">
            <div style="font-size: 36px; margin-bottom: 8px;">📉</div>
            <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Performance History Recorded Yet</p>
            <p style="margin: 4px 0 0 0; font-size: 12px;">Complete 5 diagnostic tests and 5 focus sessions to generate your trend chart.</p>
        </div>
        <?php else: ?>
        <div style="padding: 16px 0;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; font-size: 13px;">
                <span style="color: var(--text-secondary);">Readiness Growth Trend:</span>
                <span style="font-weight: 700; color: var(--primary-emerald);"><?php echo esc_html($dto->readinessScore); ?>% Current Score</span>
            </div>
            <div style="height: 10px; background: rgba(255,255,255,0.05); border-radius: 5px; overflow: hidden;">
                <div style="width: <?php echo min(100, max(5, $dto->readinessScore)); ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-purple) 0%, var(--primary-gold) 50%, var(--primary-emerald) 100%);"></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- 5. Subject Performance Breakdown -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px;">
        <div class="cnm-card-header">
            <h3 class="cnm-title-section">📚 Subject-wise Readiness Breakdown</h3>
            <span class="cnm-label-small cnm-badge-gold">Diagnostic Profile</span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 14px;">
            <?php 
            $subjectsList = $showBio 
                ? ['Physics' => 'physics', 'Chemistry' => 'chemistry', 'Biology' => 'biology']
                : ['Physics' => 'physics', 'Chemistry' => 'chemistry', 'Mathematics' => 'mathematics'];

            foreach ($subjectsList as $label => $key):
                $score = $dto->subjectReadiness[$key] ?? null;
                $count = $dto->subjectTestCounts[$key] ?? 0;
                $pct = ($count > 0 && $score !== null) ? (int)$score : 0;
            ?>
            <div style="padding: 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 10px; display: flex; flex-direction: column; gap: 8px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 14px; font-weight: 700; color: var(--text-primary);"><?php echo $label; ?></span>
                    <span class="cnm-label-small" style="color: <?php echo $count > 0 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $count > 0 ? $score . '%' : 'No Data Yet'; ?>
                    </span>
                </div>
                <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 3px; overflow: hidden;">
                    <div style="width: <?php echo $pct; ?>%; height: 100%; background: var(--primary-gold);"></div>
                </div>
                <span style="font-size: 11.5px; color: var(--text-secondary);"><?php echo $count > 0 ? "{$count} test attempts logged" : 'No test attempts logged yet'; ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 6. Strongest Areas & Biggest Opportunities (2-Column Grid) -->
    <div class="cnm-snapshot-grid-2col" style="margin-top: 20px;">
        <!-- Strongest Areas -->
        <div class="cnm-card cnm-glass-card">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section" style="color: var(--primary-emerald);">🛡️ Strongest Academic Areas</h3>
                <span class="cnm-label-small" style="color: var(--primary-emerald);">High Accuracy</span>
            </div>
            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px;">
                <?php
                $strongNodes = [];
                foreach ($dto->activeWeaknesses as $w) {
                    if (($w['accuracy'] ?? 0) >= 70) {
                        $strongNodes[] = $w;
                    }
                }
                if (empty($strongNodes)):
                ?>
                <div style="padding: 20px; text-align: center; color: var(--text-muted); font-size: 12.5px;">
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No High-Confidence Strengths Mapped Yet</p>
                    <p style="margin: 4px 0 0 0;">Log additional test scores to map subject strength nodes.</p>
                </div>
                <?php else: ?>
                    <?php foreach ($strongNodes as $node): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.2); border-radius: 8px;">
                        <span style="font-size: 13px; font-weight: 600; color: var(--text-primary);"><?php echo esc_html($node['sub_topic_name'] ?? ''); ?></span>
                        <span style="font-size: 12px; font-weight: 800; color: var(--primary-emerald);"><?php echo (int)($node['accuracy'] ?? 0); ?>%</span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Biggest Opportunities (Weaknesses) -->
        <div class="cnm-card cnm-glass-card">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section" style="color: #F43F5E;">🎯 Biggest Opportunities for Growth</h3>
                <span class="cnm-label-small" style="color: #F43F5E;">Priority Gaps</span>
            </div>
            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 12px;">
                <?php if (empty($dto->weaknesses)): ?>
                <div style="padding: 20px; text-align: center; color: var(--text-muted); font-size: 12.5px;">
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Priority Weakness Gaps</p>
                    <p style="margin: 4px 0 0 0;">Your subject nodes are currently operating at optimal readiness.</p>
                </div>
                <?php else: ?>
                    <?php foreach ($dto->weaknesses as $weakness): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: rgba(244,63,94,0.05); border: 1px solid rgba(244,63,94,0.2); border-radius: 8px;">
                        <div>
                            <div style="font-size: 13px; font-weight: 600; color: var(--text-primary);"><?php echo esc_html($weakness['topic_name']); ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);">Gravity: <?php echo (int) $weakness['gravity']; ?></div>
                        </div>
                        <span style="font-size: 12px; font-weight: 800; color: #F43F5E;"><?php echo (int) $weakness['score']; ?>%</span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 7. Today's AI Recommendation Callout -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; align-items: flex-start; gap: 14px;">
            <div style="font-size: 24px;">💡</div>
            <div>
                <h4 style="margin: 0 0 4px 0; font-size: 14.5px; font-weight: 700; color: var(--primary-gold);">Today's Command Center Recommendation</h4>
                <p style="margin: 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                    <?php if (!empty($dto->weaknesses)): ?>
                        Target your highest-gravity weakness node (<strong><?php echo esc_html($dto->weaknesses[0]['topic_name']); ?></strong>) with a 25-minute focus session today to accelerate rank band upgrade.
                    <?php else: ?>
                        Complete a new diagnostic test to update your subject node accuracy maps and refine your predicted rank band.
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>

    <!-- 8. Weekly Progress Snapshot (3 Cards) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-top: 20px;">
        <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
            <span class="cnm-label-small">Weekly Focus Minutes</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-purple); margin-top: 4px;"><?php echo (int) $dto->weeklyActiveMinutes; ?> Mins</div>
            <span style="font-size: 11px; color: var(--text-muted);"><?php echo $weeklyHrs; ?> total focus hours</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
            <span class="cnm-label-small">Daily Missions Completed</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;"><?php echo (int) $dto->missionsCount; ?> Missions</div>
            <span style="font-size: 11px; color: var(--text-muted);"><?php echo count($dto->dailyMissions); ?> scheduled today</span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
            <span class="cnm-label-small">Diagnostic Tests Logged</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;"><?php echo (int) $dto->testsCount; ?> Tests</div>
            <span style="font-size: 11px; color: var(--text-muted);">Verified test attempts</span>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Rank Snapshot Command Center Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-rank-snapshot-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-snapshot-header-bar {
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

.cnm-snapshot-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(139, 92, 246, 0.12);
    border: 1px solid rgba(139, 92, 246, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-snapshot-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-snapshot-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-snapshot-hero-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.cnm-snapshot-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 12px;
    padding: 18px 20px;
    backdrop-filter: blur(10px);
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.cnm-snapshot-card-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-snapshot-card-val {
    font-size: 24px;
    font-weight: 800;
}

.cnm-snapshot-card-sub {
    font-size: 11.5px;
    color: var(--text-secondary);
}

.cnm-snapshot-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-snapshot-lock-overlay {
    position: absolute;
    inset: 0;
    background: rgba(10, 10, 15, 0.92);
    backdrop-filter: blur(6px);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 20px;
    text-align: center;
    z-index: 10;
}

.cnm-snapshot-lock-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    margin-bottom: 8px;
}
</style>
