<?php
/**
 * Parent Portal Partial: At-a-Glance Verdict, KPIs, Score Trend, Heatmap, Coverage & Guidance
 */
if (!defined('ABSPATH')) {
    exit;
}

$verdict         = is_array($parentPayload['verdict'] ?? null) ? $parentPayload['verdict'] : [];
$scoreTrend      = is_array($parentPayload['score_trend'] ?? null) ? $parentPayload['score_trend'] : [];
$subjectScores   = is_array($parentPayload['subject_scores'] ?? null) ? $parentPayload['subject_scores'] : [];
$heatmap         = is_array($parentPayload['heatmap'] ?? null) ? $parentPayload['heatmap'] : [];
$coverage        = is_array($parentPayload['syllabus_coverage'] ?? null) ? $parentPayload['syllabus_coverage'] : [];
$batchAvg        = is_array($parentPayload['batch_average'] ?? null) ? $parentPayload['batch_average'] : [];
$weeklyGuidance  = is_array($parentPayload['weekly_guidance'] ?? null) ? $parentPayload['weekly_guidance'] : [];
$renewalReminder = is_array($parentPayload['commerce']['renewal_reminder'] ?? null) ? $parentPayload['commerce']['renewal_reminder'] : null;

$verdictTone   = (string) ($verdict['tone'] ?? 'info');
$verdictStatus = (string) ($verdict['label'] ?? 'On track');
$verdictReason = (string) ($verdict['reason'] ?? '');
$verdictDelta  = (string) ($verdict['delta_badge'] ?? '');

$focusDelta    = (int) ($parentSummary['focus_wow_delta_min'] ?? 0);
$missionsDelta = (int) ($parentSummary['missions_wow_delta'] ?? 0);
?>
<div class="cnm-content-page" id="page-dashboard">
    <?php if ($renewalReminder !== null): ?>
        <div class="cnm-parent-renewal-alert <?php echo ($renewalReminder['urgency'] ?? '') === 'critical' ? 'is-critical' : ''; ?>" id="cnmParentRenewalAlert" role="status">
            <div>
                <span class="cnm-parent-badge-warning"><?php echo esc_html((string) $renewalReminder['badge']); ?></span>
                <p class="cnm-u-m-0 cnm-u-mt-1"><?php echo esc_html((string) $renewalReminder['message']); ?></p>
            </div>
            <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-action-btn is-gold">
                <?php echo cnm_esc_t('Renew Plan Now', $activeLang); ?> &rarr;
            </a>
        </div>
    <?php endif; ?>

    <!-- 1. At-a-Glance Headline Verdict -->
    <section class="cnm-parent-verdict-banner is-<?php echo esc_attr($verdictTone); ?>" id="cnmParentVerdictBanner" aria-label="<?php echo cnm_esc_t('Weekly Headline Verdict', $activeLang); ?>">
        <div>
            <span class="cnm-parent-kpi-eyebrow"><?php echo cnm_esc_t('At-a-Glance Verdict', $activeLang); ?></span>
            <h2 class="cnm-parent-verdict-title" id="cnmParentVerdictLabel"><?php echo cnm_esc_t($verdictStatus, $activeLang); ?></h2>
            <p class="cnm-parent-verdict-reason" id="cnmParentVerdictReason"><?php echo esc_html($verdictReason); ?></p>
        </div>
        <span class="cnm-parent-scope-badge" id="cnmParentVerdictDelta"><?php echo esc_html($verdictDelta); ?></span>
    </section>

    <!-- 2. Live Weekly Academic Summary Cards -->
    <section class="cnm-parent-kpi-grid" aria-label="<?php echo cnm_esc_t('Weekly Academic Summary', $activeLang); ?>">
        <div class="cnm-parent-kpi-card" id="cnmParentCardFocus">
            <span class="cnm-parent-kpi-eyebrow"><?php echo cnm_esc_t('Study Focus Time (7 Days)', $activeLang); ?></span>
            <div class="cnm-parent-kpi-val"><?php echo (int) $weeklyFocusMinutes; ?> min</div>
            <span class="cnm-parent-wow-delta"><?php echo esc_html(($focusDelta >= 0 ? '+' : '') . $focusDelta . ' min vs last week'); ?></span>
            <span class="cnm-parent-kpi-sub">
                <?php echo (int) $weeklyFocusSessions; ?> completed focus session<?php echo $weeklyFocusSessions === 1 ? '' : 's'; ?> verified on timer.
            </span>
        </div>

        <div class="cnm-parent-kpi-card" id="cnmParentCardMissions">
            <span class="cnm-parent-kpi-eyebrow"><?php echo cnm_esc_t('Missions Completed (7 Days)', $activeLang); ?></span>
            <div class="cnm-parent-kpi-val"><?php echo (int) $completedMissionsWeek; ?></div>
            <span class="cnm-parent-wow-delta"><?php echo esc_html(($missionsDelta >= 0 ? '+' : '') . $missionsDelta . ' vs last week'); ?></span>
            <span class="cnm-parent-kpi-sub"><?php echo cnm_esc_t('Planned study & revision blocks confirmed finished this week.', $activeLang); ?></span>
        </div>

        <div class="cnm-parent-kpi-card" id="cnmParentCardTests">
            <span class="cnm-parent-kpi-eyebrow"><?php echo cnm_esc_t('Recent Verified Tests', $activeLang); ?></span>
            <div class="cnm-parent-kpi-val">
                <?php echo $latestTest ? esc_html((string) $latestTest['percentage'] . '%') : esc_html((string) $recentTestsCount . ' Logged'); ?>
            </div>
            <span class="cnm-parent-kpi-sub">
                <?php if ($latestTest): ?>
                    Latest: <?php echo esc_html((string) $latestTest['name']); ?> (<?php echo esc_html((string) $latestTest['score']); ?> · <?php echo !empty($latestTest['is_manual']) ? 'Self-reported' : 'Verified CBT'; ?>)
                <?php else: ?>
                    <?php echo (int) $recentTestsCount; ?> test score records logged so far.
                <?php endif; ?>
            </span>
        </div>

        <div class="cnm-parent-kpi-card" id="cnmParentCardPlan">
            <span class="cnm-parent-kpi-eyebrow"><?php echo cnm_esc_t('Active Plan / Trial Status', $activeLang); ?></span>
            <div class="cnm-parent-kpi-val is-plan"><?php echo esc_html((string) ($planStatus['tier_label'] ?? 'Starter')); ?></div>
            <span class="cnm-parent-kpi-sub"><?php echo esc_html((string) ($planStatus['expiry_display'] ?? '')); ?></span>
            <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-no-print cnm-parent-gold-link">
                <?php echo cnm_esc_t('Manage / Upgrade Plan', $activeLang); ?> &rarr;
            </a>
        </div>
    </section>

    <!-- 3. Score Trend Chart & Syllabus Coverage + Cohort Comparison -->
    <div class="cnm-parent-two-col">
        <section class="cnm-parent-section-card" id="cnmParentScoreTrendCard" aria-label="<?php echo cnm_esc_t('Test Score Trend', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Score Trend Timeline', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Chronological mock & checkpoint percentages. Verified CBT and self-reported logs are labeled distinctly.', $activeLang); ?></p>
            <?php if (empty($scoreTrend)): ?>
                <p class="cnm-parent-muted"><?php echo cnm_esc_t('No test scores logged yet. Trend chart appears automatically after the first test.', $activeLang); ?></p>
            <?php else: ?>
                <?php
                $countPts = count($scoreTrend);
                $svgW = 460;
                $svgH = 160;
                $padX = 28;
                $padY = 20;
                $plotW = $svgW - (2 * $padX);
                $plotH = $svgH - (2 * $padY);
                $polyCoords = [];
                $dotItems = [];
                foreach ($scoreTrend as $idx => $pt) {
                    $x = $countPts === 1 ? ($svgW / 2) : ($padX + ($idx / ($countPts - 1)) * $plotW);
                    $y = $padY + ((100.0 - (float) $pt['percentage']) / 100.0) * $plotH;
                    $polyCoords[] = round($x, 1) . ',' . round($y, 1);
                    $dotItems[] = ['x' => round($x, 1), 'y' => round($y, 1), 'pt' => $pt];
                }
                ?>
                <div class="cnm-parent-chart-wrap">
                    <svg class="cnm-parent-trend-svg" viewBox="0 0 460 160" role="img" aria-label="Test Score Trend Chart">
                        <line x1="28" y1="20" x2="432" y2="20" class="cnm-parent-trend-grid" />
                        <line x1="28" y1="80" x2="432" y2="80" class="cnm-parent-trend-grid" />
                        <line x1="28" y1="140" x2="432" y2="140" class="cnm-parent-trend-grid" />
                        <?php if ($countPts > 1): ?>
                            <polyline points="<?php echo esc_attr(implode(' ', $polyCoords)); ?>" class="cnm-parent-trend-line" />
                        <?php endif; ?>
                        <?php foreach ($dotItems as $d): ?>
                            <circle cx="<?php echo esc_attr((string) $d['x']); ?>" cy="<?php echo esc_attr((string) $d['y']); ?>" r="5" class="cnm-parent-trend-dot <?php echo !empty($d['pt']['is_manual']) ? 'is-manual' : ''; ?>">
                                <title><?php echo esc_html((string) $d['pt']['label'] . ': ' . $d['pt']['percentage'] . '% (' . $d['pt']['source_label'] . ')'); ?></title>
                            </circle>
                        <?php endforeach; ?>
                        <text x="4" y="24" class="cnm-parent-trend-label">100%</text>
                        <text x="10" y="84" class="cnm-parent-trend-label">50%</text>
                        <text x="16" y="144" class="cnm-parent-trend-label">0%</text>
                    </svg>
                </div>
            <?php endif; ?>

            <div class="cnm-u-mt-4" id="cnmParentSubjectScoresBox">
                <p class="cnm-parent-kpi-sub cnm-u-mb-2">
                    <?php echo cnm_esc_t('Subject-wise Assessed Scores (separate from lesson completion %):', $activeLang); ?>
                </p>
                <?php if (empty($subjectScores)): ?>
                    <p class="cnm-parent-muted"><?php echo cnm_esc_t('Subject-wise test trends appear after subject-tagged tests are logged.', $activeLang); ?></p>
                <?php else: ?>
                    <div class="cnm-parent-heatmap-grid">
                        <?php foreach ($subjectScores as $ss): ?>
                            <div class="cnm-parent-heat-cell">
                                <div class="cnm-parent-heat-subj"><?php echo esc_html((string) $ss['subject_name']); ?></div>
                                <div class="cnm-parent-heat-chap">
                                    <?php echo esc_html((string) $ss['avg_pct']); ?>% <?php echo cnm_esc_t('avg', $activeLang); ?>
                                    <?php if ($ss['delta_pct'] !== null): ?>
                                        <span class="cnm-parent-wow-delta">
                                            (<?php echo esc_html(((float) $ss['delta_pct'] >= 0 ? '+' : '') . $ss['delta_pct'] . '%'); ?>)
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="cnm-parent-heat-meta">
                                    <?php echo (int) $ss['attempts']; ?> <?php echo cnm_esc_t('test(s)', $activeLang); ?> · <?php echo esc_html((string) $ss['source_label']); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="cnm-parent-section-card" id="cnmParentCoverageCard" aria-label="<?php echo cnm_esc_t('Syllabus Coverage & Cohort Context', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Syllabus Coverage & Cohort Context', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub">
                <?php echo sprintf('%d of %d published lessons completed (%s%% overall).', (int) ($coverage['completed_lessons'] ?? 0), (int) ($coverage['total_lessons'] ?? 0), esc_html((string) ($coverage['coverage_pct'] ?? 0))); ?>
            </p>
            <?php if (!empty($coverage['subjects'])): ?>
                <?php foreach (array_slice($coverage['subjects'], 0, 4) as $subCov): ?>
                    <div class="cnm-parent-coverage-row">
                        <div class="cnm-parent-coverage-top">
                            <span><?php echo esc_html((string) $subCov['subject']); ?></span>
                            <span><?php echo esc_html((string) $subCov['coverage_pct']); ?>%</span>
                        </div>
                        <div class="cnm-parent-progress-track">
                            <progress class="cnm-parent-progress-native" value="<?php echo (int) min(100, max(0, round((float) $subCov['coverage_pct']))); ?>" max="100"></progress>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="cnm-parent-muted"><?php echo cnm_esc_t('Published syllabus coverage will populate as lessons are completed.', $activeLang); ?></p>
            <?php endif; ?>

            <div class="cnm-u-mt-4" id="cnmParentBatchAvgBox">
                <?php if (!empty($batchAvg['visible'])): ?>
                    <span class="cnm-parent-badge-success">
                        <?php echo esc_html((string) $batchAvg['stream']); ?> Cohort Avg: <?php echo esc_html((string) $batchAvg['batch_avg_pct']); ?>%
                    </span>
                    <p class="cnm-parent-kpi-sub cnm-u-mt-1"><?php echo esc_html((string) $batchAvg['notice']); ?></p>
                <?php else: ?>
                    <span class="cnm-parent-scope-badge"><?php echo cnm_esc_t('Cohort Threshold Protected (< 30)', $activeLang); ?></span>
                    <p class="cnm-parent-kpi-sub cnm-u-mt-1"><?php echo esc_html((string) ($batchAvg['notice'] ?? 'Cohort average hidden below 30 active peers.')); ?></p>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- 4. Subject & Chapter Strength Heat-Map -->
    <section class="cnm-parent-section-card" id="cnmParentHeatmapCard" aria-label="<?php echo cnm_esc_t('Subject and Chapter Strength Heat-Map', $activeLang); ?>">
        <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Subject & Chapter Strength Heat-Map', $activeLang); ?></h2>
        <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Derived from Weakness Radar and assessed test accuracy. Zero fabricated placeholder metrics.', $activeLang); ?></p>
        <?php if (empty($heatmap)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('Chapter strength tiles unlock after your child completes checkpoints or scored tests.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-heatmap-grid">
                <?php foreach ($heatmap as $cell): ?>
                    <div class="cnm-parent-heat-cell is-<?php echo esc_attr((string) $cell['band']); ?>">
                        <div class="cnm-parent-heat-subj"><?php echo esc_html((string) $cell['subject']); ?></div>
                        <div class="cnm-parent-heat-chap" data-no-i18n="1"><?php echo esc_html((string) $cell['chapter']); ?></div>
                        <div class="cnm-parent-heat-meta">
                            <strong><?php echo esc_html((string) $cell['accuracy_pct']); ?>%</strong> · <?php echo esc_html((string) $cell['band_label']); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 5. How You Can Help This Week -->
    <section class="cnm-parent-section-card" id="cnmParentHelpCard" aria-label="<?php echo cnm_esc_t('How You Can Help This Week', $activeLang); ?>">
        <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('How You Can Help This Week', $activeLang); ?></h2>
        <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Supportive, non-intrusive parent actions aligned with your child’s weekly rhythm.', $activeLang); ?></p>
        <div class="cnm-parent-guidance-list">
            <?php foreach ($weeklyGuidance as $tip): ?>
                <div class="cnm-parent-guidance-item">
                    <strong><?php echo cnm_esc_t((string) $tip['title'], $activeLang); ?></strong>
                    <p><?php echo esc_html((string) $tip['action']); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 6. Direct Read-Only Jump Links -->
    <section class="cnm-parent-jump-grid cnm-parent-no-print" aria-label="<?php echo cnm_esc_t('Direct Read-Only Academic Views', $activeLang); ?>">
        <a href="<?php echo esc_url($weeklyPlannerUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpPlanner">
            <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
            <strong class="cnm-parent-jump-title"><?php echo cnm_esc_t('Weekly Study Planner', $activeLang); ?> &rarr;</strong>
            <span class="cnm-parent-kpi-sub"><?php echo cnm_esc_t('View scheduled blocks, subject balance, and planned weekly capacity.', $activeLang); ?></span>
        </a>
        <a href="<?php echo esc_url($progressWinsUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpProgress">
            <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
            <strong class="cnm-parent-jump-title"><?php echo cnm_esc_t('Progress & Wins', $activeLang); ?> &rarr;</strong>
            <span class="cnm-parent-kpi-sub"><?php echo cnm_esc_t('Inspect verified academic milestones, streaks, and activity history.', $activeLang); ?></span>
        </a>
        <a href="<?php echo esc_url($mockAutopsyUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpAutopsy">
            <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
            <strong class="cnm-parent-jump-title"><?php echo cnm_esc_t('Mock Autopsy', $activeLang); ?> &rarr;</strong>
            <span class="cnm-parent-kpi-sub"><?php echo cnm_esc_t('Review test error categories and scheduled follow-through corrections.', $activeLang); ?></span>
        </a>
    </section>

    <!-- 7. Explicit Minor Privacy Boundary Card -->
    <section class="cnm-parent-privacy-card" id="cnmParentMinorPrivacyCard" aria-label="<?php echo cnm_esc_t('Student Privacy Protection', $activeLang); ?>">
        <div>
            <span class="cnm-parent-privacy-eyebrow"><?php echo cnm_esc_t('Minor Privacy Protection · Psychological Safety', $activeLang); ?></span>
            <h2 class="cnm-parent-privacy-title"><?php echo cnm_esc_t('Personal REWIRE Reflections Remain Strictly Private', $activeLang); ?></h2>
            <p class="cnm-parent-privacy-copy">
                <?php echo cnm_esc_t('Your Parent Portal shows verified academic consistency, focus time, lessons, and test scores. Personal mindset journals, REWIRE brain dumps, stress logs, and private annotations stay confidential to your child so they can reflect honestly without pressure.', $activeLang); ?>
            </p>
        </div>
        <span class="cnm-parent-privacy-badge"><?php echo cnm_esc_t('REWIRE Private Space Protected', $activeLang); ?></span>
    </section>
</div>
