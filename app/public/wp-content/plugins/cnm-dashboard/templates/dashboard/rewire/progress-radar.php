<?php
/**
 * Component: REWIRE -> Progress Analytics (Progress Radar)
 * Accent Color: Cyan (#06b6d4)
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

$trendRows     = $analytics->getBehaviourTrend($studentId, 4);
$summary       = $analytics->getWeeklySummary($studentId);
$reflection    = $analytics->getAutomatedWeeklyReflection($studentId);
$personalBests = $analytics->getPersonalBests($studentId, 'progress_radar');
$aiInsight     = $insights->generateTrendInsight($trendRows);

$weeklyReview  = $analytics->getWeeklyReviewCeremony($studentId);
?>

<div class="cnm-desktop-layout" id="rewireProgressRadarWrapper">
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag" style="color: #06b6d4;">REWIRE • LONGITUDINAL ANALYTICS</span>
            <h1 class="cnm-page-title">Progress Analytics</h1>
            <p class="cnm-page-subtitle">Am I genuinely improving? Behavioural trajectories mapped week-by-week.</p>
        </div>
        <div class="cnm-header-badge">
            Target Exam: <strong style="color:#06b6d4;"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            <div class="cnm-workspace-card" style="border-top: 3px solid #06b6d4;">
                <div class="cnm-card-section-title" style="color:#06b6d4;">
                    <span>📖</span> AUTOMATED WEEKLY REFLECTION DIARY
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:14px;">
                    <div style="background:rgba(255,255,255,0.03); padding:14px; border-radius:10px; border:1px solid rgba(255,255,255,0.05);">
                        <div style="font-size:11px; color:#10b981; font-weight:800;">✔ BIGGEST WIN</div>
                        <div style="font-size:13px; color:#e2e8f0; margin-top:6px; line-height:1.5;"><?php echo esc_html($reflection['biggest_win']); ?></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.03); padding:14px; border-radius:10px; border:1px solid rgba(255,255,255,0.05);">
                        <div style="font-size:11px; color:#f87171; font-weight:800;">✔ BIGGEST STRUGGLE</div>
                        <div style="font-size:13px; color:#e2e8f0; margin-top:6px; line-height:1.5;"><?php echo esc_html($reflection['biggest_struggle']); ?></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.03); padding:14px; border-radius:10px; border:1px solid rgba(255,255,255,0.05);">
                        <div style="font-size:11px; color:#fbbf24; font-weight:800;">✔ BEHAVIOUR CHANGED</div>
                        <div style="font-size:13px; color:#e2e8f0; margin-top:6px; line-height:1.5;"><?php echo esc_html($reflection['behaviour_changed']); ?></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.03); padding:14px; border-radius:10px; border:1px solid rgba(255,255,255,0.05);">
                        <div style="font-size:11px; color:#06b6d4; font-weight:800;">✔ FOCUS IMPROVED</div>
                        <div style="font-size:13px; color:#e2e8f0; margin-top:6px; line-height:1.5;"><?php echo esc_html($reflection['focus_improved']); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">
            <!-- Summary Metrics -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">WEEKLY SCORE METRICS</div>
                <div class="cnm-stats-row">
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#06b6d4;"><?php echo (int)$summary['behaviour_score']; ?></div>
                        <div class="cnm-stat-label">Score</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#06b6d4;"><?php echo (int)$summary['momentum']; ?>%</div>
                        <div class="cnm-stat-label">Momentum</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#10b981;"><?php echo (int)$summary['recovery']; ?>%</div>
                        <div class="cnm-stat-label">Recovery</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#fbbf24;"><?php echo (int)$summary['discipline']; ?>%</div>
                        <div class="cnm-stat-label">Discipline</div>
                    </div>
                </div>
            </div>

            <!-- AI Coach Interpretation -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #06b6d4; background: rgba(6,182,212,0.03);">
                <div class="cnm-card-section-title" style="color:#06b6d4;">TRAJECTORY INTERPRETATION</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>
        </div>

        <!-- FULL-WIDTH BOTTOM HISTORY SECTION -->
        <div class="cnm-bottom-history-section">
            <div class="cnm-workspace-card">
                <div class="cnm-card-section-title" style="color:#06b6d4;">📜 WEEKLY REVIEW CEREMONY (<?php echo esc_html($weeklyReview['week_title']); ?>)</div>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                    <div>
                        <span style="font-size:12px; color:#94a3b8;">Theme</span>
                        <div style="font-size:18px; font-weight:800; color:#fff;"><?php echo esc_html($weeklyReview['theme']); ?></div>
                    </div>
                    <div style="text-align:right;">
                        <span style="font-size:12px; color:#94a3b8;">Overall Grade</span>
                        <div style="font-size:28px; font-weight:900; color:#06b6d4;"><?php echo esc_html($weeklyReview['grade']); ?></div>
                    </div>
                </div>
                <p style="font-size:13px; color:#cbd5e1; font-style:italic; margin:0; background:rgba(255,255,255,0.03); padding:12px; border-radius:8px;">
                    "<?php echo esc_html($weeklyReview['coach_note']); ?>"
                </p>
            </div>
        </div>

    </div>
</div>
