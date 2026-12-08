<?php
/**
 * Partial: Today Screen Above-the-Fold Hero (Simple Study Desk Primary Next Action + Gamified HUD)
 */
if (!defined('ABSPATH')) {
    return;
}

$ovCallsign = function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($targetStudentId) : 'Quantum_Scholar';
$ovXpInLevel = max(0, (int) ($xpBoost['xp_in_level'] ?? ($totalXpVal % 300)));
$ovXpToNext = max(250, (int) ($xpBoost['xp_needed_for_level'] ?? (250 + max(0, $currentLevel - 1) * 50)));
$ovXpPct = min(100, max(4, (int) round(($ovXpInLevel / max(1, $ovXpToNext)) * 100)));
$ovStrokeDash = 163.36;
$ovStrokeOffset = round($ovStrokeDash * (1 - ($ovXpPct / 100)), 2);
$ovMultiplier = ($streakDays >= 30) ? '1.5x' : (($streakDays >= 14) ? '1.4x' : (($streakDays >= 7) ? '1.25x' : (($streakDays >= 3) ? '1.15x' : '1.0x')));
$ovSubjectPower = is_array($pulseSnapshot['subject_power'] ?? null) ? $pulseSnapshot['subject_power'] : [
    ['name' => 'Physics', 'ovr' => (int) $readinessPct],
    ['name' => 'Chemistry', 'ovr' => (int) $readinessPct],
    ['name' => $isNeet ? 'Biology' : 'Mathematics', 'ovr' => (int) $readinessPct],
];
$ovLeagueSummary = is_array($pulseSnapshot['league_summary'] ?? null) ? $pulseSnapshot['league_summary'] : [];
$ovLeagueLabel = (string) ($ovLeagueSummary['league_label'] ?? 'Bronze League');
$ovLeagueRank = (int) ($ovLeagueSummary['rank'] ?? 0);
$ovCohortUnlocked = !empty($ovLeagueSummary['cohort_unlocked']);
$ovCohortActive = (int) ($ovLeagueSummary['active_cohort_size'] ?? 0);
$ovCohortMin = (int) ($ovLeagueSummary['min_cohort_size'] ?? 30);
$ovRankMomentum = (int) ($pulseSnapshot['xp_momentum_score'] ?? 0);

$ovVisualTelemetry = [];
$ovFallbackMomentum = [];
try {
    $ovXpEngineClass = '\\CNM\\Dashboard\\Services\\Gamification\\UnifiedXPEngine';
    if (class_exists($ovXpEngineClass)) {
        global $wpdb;
        $ovXpEngine = new $ovXpEngineClass($wpdb);
        if (method_exists($ovXpEngine, 'getVisualTelemetry')) {
            $ovVisualTelemetry = (array) $ovXpEngine->getVisualTelemetry($targetStudentId, $isNeet);
        } elseif (method_exists($ovXpEngine, 'computeBalancedMomentum')) {
            $ovFallbackMomentum = (array) $ovXpEngine->computeBalancedMomentum($targetStudentId);
        }
    }
} catch (\Throwable $e) {
    $ovVisualTelemetry = [];
}

if (!empty($ovVisualTelemetry['subject_power']) && is_array($ovVisualTelemetry['subject_power'])) {
    $ovSubjectPower = $ovVisualTelemetry['subject_power'];
}

$ovDailyXp14d = [];
if (!empty($ovVisualTelemetry['daily_xp_14d']) && is_array($ovVisualTelemetry['daily_xp_14d'])) {
    foreach ($ovVisualTelemetry['daily_xp_14d'] as $pt) {
        if (is_array($pt)) {
            $ovDailyXp14d[] = ['label' => (string) ($pt['label'] ?? ($pt['date'] ?? '')), 'value' => max(0, (int) ($pt['value'] ?? 0))];
        }
    }
}
if (count($ovDailyXp14d) < 7) {
    $ovDailyXp14d = [];
    for ($dIdx = 13; $dIdx >= 0; $dIdx--) {
        $ts = strtotime("-{$dIdx} days");
        $ovDailyXp14d[] = ['label' => function_exists('wp_date') ? wp_date('M j', $ts) : gmdate('M j', $ts), 'value' => 0];
    }
}
$ovTotal14dXp = isset($ovVisualTelemetry['total_14d_xp']) ? max(0, (int) $ovVisualTelemetry['total_14d_xp']) : array_sum(array_column($ovDailyXp14d, 'value'));
$ovSparklinePayload = ['points' => $ovDailyXp14d, 'unit' => 'XP', 'accent' => 'gold'];

$ovPillarRadarAxes = [];
if (!empty($ovVisualTelemetry['pillar_radar']) && is_array($ovVisualTelemetry['pillar_radar'])) {
    foreach ($ovVisualTelemetry['pillar_radar'] as $ax) {
        if (is_array($ax)) {
            $ovPillarRadarAxes[] = ['label' => (string) ($ax['label'] ?? 'Pillar'), 'value' => max(0, min(100, (int) ($ax['value'] ?? 0))), 'target' => max(10, min(100, (int) ($ax['target'] ?? 85)))];
        }
    }
}
if (count($ovPillarRadarAxes) < 4) {
    $fbPillars = is_array($ovFallbackMomentum['pillars'] ?? null) ? $ovFallbackMomentum['pillars'] : [];
    $ovPillarRadarAxes = [
        ['label' => 'Learn', 'value' => max(0, min(100, (int) ($fbPillars['learn']['fill_pct'] ?? 0))), 'target' => 85],
        ['label' => 'Practice', 'value' => max(0, min(100, (int) ($fbPillars['practice']['fill_pct'] ?? 0))), 'target' => 85],
        ['label' => 'Focus & Plan', 'value' => max(0, min(100, (int) ($fbPillars['focus_plan']['fill_pct'] ?? 0))), 'target' => 85],
        ['label' => 'Bugs & Mocks', 'value' => max(0, min(100, (int) ($fbPillars['bugs_mocks']['fill_pct'] ?? 0))), 'target' => 85],
    ];
}
$ovRadarPayload = ['axes' => $ovPillarRadarAxes, 'accent' => 'cyan'];

$ovMomentumGaugeVal = isset($ovVisualTelemetry['xp_momentum_score'])
    ? max(0, min(100, (int) $ovVisualTelemetry['xp_momentum_score']))
    : (isset($ovFallbackMomentum['xp_momentum_score']) ? max(0, min(100, (int) $ovFallbackMomentum['xp_momentum_score'])) : max(0, min(100, $ovRankMomentum)));
$ovMomentumSublabel = $ovMomentumGaugeVal >= 75 ? 'Peak Pace' : ($ovMomentumGaugeVal >= 45 ? 'Strong Pace' : ($ovMomentumGaugeVal >= 15 ? 'Building Pace' : 'Warming Up'));
$ovGaugePayload = ['value' => $ovMomentumGaugeVal, 'max' => 100, 'label' => 'Momentum', 'sublabel' => $ovMomentumSublabel, 'unit' => '%', 'accent' => 'gold'];

$ovHeatmap56Days = [];
if (!empty($ovVisualTelemetry['heatmap_56d']) && is_array($ovVisualTelemetry['heatmap_56d'])) {
    foreach ($ovVisualTelemetry['heatmap_56d'] as $hd) {
        if (is_array($hd)) {
            $ovHeatmap56Days[] = ['date' => (string) ($hd['date'] ?? ''), 'level' => max(0, min(4, (int) ($hd['level'] ?? 0))), 'xp' => max(0, (int) ($hd['xp'] ?? 0)), 'mins' => max(0, (int) ($hd['mins'] ?? 0))];
        }
    }
}
if (count($ovHeatmap56Days) < 56) {
    $ovHeatmap56Days = [];
    foreach (array_slice($heatmap84d, -56) as $hd) {
        $ovHeatmap56Days[] = ['date' => (string) ($hd['date'] ?? ''), 'level' => max(0, min(4, (int) ($hd['intensity_level'] ?? 0))), 'xp' => max(0, (int) ($hd['xp'] ?? 0)), 'mins' => max(0, (int) ($hd['focus_minutes'] ?? 0))];
    }
}
$ovActiveDays56 = 0;
foreach ($ovHeatmap56Days as $hd) {
    if (((int) ($hd['level'] ?? 0)) > 0 || ((int) ($hd['xp'] ?? 0)) > 0 || ((int) ($hd['mins'] ?? 0)) > 0) {
        $ovActiveDays56++;
    }
}
$ovHeatmapPayload = ['days' => $ovHeatmap56Days];

$greetingName = trim((string) preg_replace('/\s*\((?:All\s+\d+\s+Programs|Demo|QA|Test)[^)]*\)\s*/i', ' ', (string) ($dto->userName ?? 'Student')));
if ($greetingName === '') {
    $greetingName = (string) ($dto->userName ?? 'Student');
}
$cleanGreetingName = trim($greetingName);
$isGenericGreeting = ($cleanGreetingName === '' || stripos($cleanGreetingName, 'Demo') === 0 || strcasecmp($cleanGreetingName, 'Student') === 0);
$todayHeadingText = $isGenericGreeting ? "Today's Study Plan" : ('Hello, ' . $cleanGreetingName . '.');
$todayPlannedCount = count((array) ($dto->todayPlannedTasks ?? []));
$todayDueRevCount = count((array) ($dto->dueReviewItems ?? []));
$todaySubText = ($todayPlannedCount > 0 || $todayDueRevCount > 0)
    ? ($todayPlannedCount . ' planned ' . ($todayPlannedCount === 1 ? 'task' : 'tasks') . ' · ' . $todayDueRevCount . ' due for revision')
    : 'Pick a topic or schedule a study block below.';
$isFirstUse = (empty($dto->dueReviewItems) && empty($dto->recentReviewedItem) && empty($dto->savedLessonProgress) && ($dto->testsCount === 0) && (($dto->todayMissionsAssigned ?? 0) === 0 && empty($dto->todayPlannedTasks)));
?>
<!-- VERSION 1: SIMPLE STUDY DESK — ONE PRIMARY NEXT ACTION CTA ABOVE THE FOLD -->
<section class="cnm-simple-only cnm-next-action-hero" id="cnmSimpleStudyDeskHero" aria-label="Primary Next Action">
    <div class="cnm-next-action-hero__top">
        <span class="cnm-next-action-hero__eyebrow"><?php echo esc_html(function_exists('cnm_t') ? cnm_t($primaryNextAction['eyebrow']) : $primaryNextAction['eyebrow']); ?></span>
        <span class="cnm-next-action-hero__meta">
            <span><?php echo esc_html($primaryNextAction['program']); ?></span>
            <?php if (!empty($primaryNextAction['duration'])): ?>
                <span aria-hidden="true">&middot;</span>
                <span><?php echo esc_html($primaryNextAction['duration']); ?></span>
            <?php endif; ?>
        </span>
    </div>
    <div class="cnm-next-action-hero__body">
        <div class="cnm-next-action-hero__copy">
            <h2 class="cnm-next-action-hero__title"><?php echo esc_html($primaryNextAction['title']); ?></h2>
            <p class="cnm-next-action-hero__done">
                <strong><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Done means:') : 'Done means:'; ?></strong>
                <?php echo esc_html($primaryNextAction['done_means']); ?>
            </p>
        </div>
        <div class="cnm-next-action-hero__actions">
            <a href="<?php echo esc_url($primaryNextAction['cta_url']); ?>" class="cnm-next-action-hero__cta" id="cnmPrimaryNextActionCta">
                <?php echo esc_html(function_exists('cnm_t') ? cnm_t($primaryNextAction['cta_label']) : $primaryNextAction['cta_label']); ?> &rarr;
            </a>
        </div>
    </div>
    <div class="cnm-next-action-hero__sublinks">
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('All Daily Missions') : 'All Daily Missions'; ?></a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Weekly Planner') : 'Weekly Planner'; ?></a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Study Timer') : 'Study Timer'; ?></a>
    </div>
</section>

<!-- VERSION 2: GAMIFIED RANK ARENA COCKPIT HUD (Opt-in via [data-cnm-mode-btn]) -->
<section class="cnm-gamified-only" id="cnmGamifiedCockpitHud" aria-label="Gamified Rank Arena HUD">
    <div class="cnm-gamified-hud-strip">
        <div class="cnm-hud-operator">
            <div class="cnm-hud-level-ring" aria-label="<?php echo esc_attr('Operator Level ' . $currentLevel); ?>">
                <svg viewBox="0 0 60 60" aria-hidden="true">
                    <circle cx="30" cy="30" r="26" fill="none" stroke="rgba(148,163,184,0.22)" stroke-width="5"/>
                    <circle cx="30" cy="30" r="26" fill="none" stroke="#F2B84B" stroke-width="5" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr((string) $ovStrokeDash); ?>" stroke-dashoffset="<?php echo esc_attr((string) $ovStrokeOffset); ?>"/>
                </svg>
                <div class="cnm-hud-level-ring__num">
                    <span id="cnmHudLevelVal"><?php echo (int) $currentLevel; ?></span>
                    <span class="cnm-hud-level-ring__lbl">LVL</span>
                </div>
            </div>
            <div class="cnm-hud-operator__meta">
                <div class="cnm-hud-operator__eyebrow">RANK ARENA · <?php echo esc_html($ovMultiplier); ?> STREAK MULTIPLIER</div>
                <div class="cnm-hud-operator__name"><?php echo esc_html($ovCallsign); ?></div>
                <div class="cnm-hud-xp-track" role="progressbar" aria-valuenow="<?php echo (int) $ovXpPct; ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="cnm-hud-xp-fill" id="cnmHudXpBarFill" style="width: <?php echo (int) $ovXpPct; ?>%;"></div>
                </div>
                <div class="cnm-hud-xp-caption">
                    <span id="cnmHudTotalXp"><?php echo esc_html(number_format($totalXpVal)); ?> Total XP</span>
                    <span><?php echo esc_html($ovXpInLevel . ' / ' . $ovXpToNext . ' XP to LVL ' . ($currentLevel + 1)); ?></span>
                </div>
            </div>
        </div>
        <a href="<?php echo esc_url(site_url('/dashboard/arena')); ?>" class="cnm-hud-stat-card">
            <span class="cnm-hud-stat-card__label">Weekly Cohort League</span>
            <?php if ($ovCohortUnlocked): ?>
                <span class="cnm-hud-stat-card__val"><?php echo $ovLeagueRank > 0 ? ('#' . $ovLeagueRank . ' · ' . esc_html($ovLeagueLabel)) : esc_html($ovLeagueLabel); ?></span>
                <span class="cnm-hud-stat-card__sub">Open Arena &amp; Rival Board &rarr;</span>
            <?php else: ?>
                <span class="cnm-hud-stat-card__val"><?php echo esc_html($ovLeagueLabel); ?></span>
                <span class="cnm-hud-stat-card__sub"><?php echo esc_html(sprintf('Unlocks at %d active students (%d/%d)', $ovCohortMin, $ovCohortActive, $ovCohortMin)); ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/rank-snapshot')); ?>" class="cnm-hud-stat-card">
            <span class="cnm-hud-stat-card__label">XP Rank Momentum &amp; Marks</span>
            <span class="cnm-hud-stat-card__val"><?php echo (int) $ovMomentumGaugeVal; ?>/100 Momentum</span>
            <span class="cnm-hud-stat-card__sub"><?php echo $recoverableMarks > 0 ? ('+' . (int) $recoverableMarks . ' Reclaimable Marks') : ('Streak: ' . (int) $streakDays . 'd Active'); ?></span>
        </a>
    </div>

    <div class="cnm-subject-power-grid" aria-label="Subject Power Ratings">
        <?php
        $ovSubjectAccents = ['cyan', 'violet', 'emerald'];
        foreach (array_values($ovSubjectPower) as $spIdx => $sp):
            $spName = (string) ($sp['name'] ?? 'Subject');
            $spOvr = max(0, min(100, (int) ($sp['ovr'] ?? 50)));
            $spFocusMins = max(0, (int) ($sp['focus_minutes'] ?? 0));
            $spAccent = $ovSubjectAccents[$spIdx % count($ovSubjectAccents)];
            $spBarPayload = ['value' => $spOvr, 'max' => 100, 'segments' => 12, 'label' => $spFocusMins > 0 ? ($spFocusMins . 'm Focus (30d)') : 'Energy Charge', 'unit' => 'OVR', 'accent' => $spAccent];
        ?>
            <div class="cnm-subject-power-card">
                <div class="cnm-subject-power-card__top">
                    <span class="cnm-subject-power-card__name"><?php echo esc_html($spName); ?> Power</span>
                    <span class="cnm-subject-power-card__ovr"><?php echo (int) $spOvr; ?> <small class="cnm-u-text-10 cnm-opacity-75">OVR</small></span>
                </div>
                <div class="cnm-gchart-mount" data-cnm-chart="segmented-xp-bar" data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($spBarPayload)); ?>" aria-label="<?php echo esc_attr($spName . ' Power ' . $spOvr . ' out of 100 OVR'); ?>"></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="cnm-gchart-grid cnm-gamified-only" id="cnmGamifiedOverviewCharts" aria-label="Gamified Analytics Deck">
        <div class="cnm-gchart-card cnm-gamified-only">
            <div class="cnm-gchart-head"><span class="cnm-gchart-eyebrow">14-DAY XP VELOCITY</span><span class="cnm-gchart-badge">+<?php echo esc_html(number_format($ovTotal14dXp)); ?> XP</span></div>
            <div class="cnm-gchart-mount" data-cnm-chart="area-sparkline" data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovSparklinePayload)); ?>" aria-label="14-Day XP Velocity Chart"></div>
        </div>
        <div class="cnm-gchart-card cnm-gamified-only">
            <div class="cnm-gchart-head"><span class="cnm-gchart-eyebrow">4-PILLAR STUDY BALANCE</span><span class="cnm-gchart-badge">Target 85%</span></div>
            <div class="cnm-gchart-mount" data-cnm-chart="spider-radar" data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovRadarPayload)); ?>" aria-label="4-Pillar Study Balance Radar"></div>
        </div>
        <div class="cnm-gchart-card cnm-gamified-only">
            <div class="cnm-gchart-head"><span class="cnm-gchart-eyebrow">RANK MOMENTUM SPEEDOMETER</span><span class="cnm-gchart-badge"><?php echo (int) $ovMomentumGaugeVal; ?>/100</span></div>
            <div class="cnm-gchart-mount" data-cnm-chart="radial-gauge" data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovGaugePayload)); ?>" aria-label="Rank Momentum Speedometer Gauge"></div>
        </div>
        <div class="cnm-gchart-card cnm-gamified-only">
            <div class="cnm-gchart-head"><span class="cnm-gchart-eyebrow">8-WEEK CONSISTENCY MATRIX</span><span class="cnm-gchart-badge"><?php echo (int) $ovActiveDays56; ?> / 56 Active Days</span></div>
            <div class="cnm-gchart-mount" data-cnm-chart="heatmap-grid" data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovHeatmapPayload)); ?>" aria-label="8-Week Consistency Flame Matrix"></div>
        </div>
    </div>
</section>

<div class="title-row cnm-today-title-row">
    <div>
        <div class="eyebrow"><?php echo $isFirstUse ? 'GETTING STARTED' : "TODAY'S PLAN"; ?></div>
        <h1><?php echo esc_html($todayHeadingText); ?></h1>
        <p><?php echo esc_html($todaySubText); ?></p>
    </div>
    <div class="cnm-today-header-controls">
        <?php if (!$isParentObserver): ?>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-review')); ?>" id="cnmWeeklyReviewNudgePill" class="cnm-weekly-nudge-pill">Weekly Review &rarr;</a>
        <?php endif; ?>
        <div class="date cnm-u-text-right"><?php echo esc_html($dto->configuredDateFormatted); ?></div>
        <div class="cnm-vibe-inline-bar" id="cnmVibeModeBar" role="region" aria-label="Daily Study Pace">
            <span class="sr" id="cnmActiveVibeBadge"><?php echo $activeVibeMode === 'beast' ? 'High Focus' : ($activeVibeMode === 'mvd' ? 'Light Day' : 'Balanced'); ?></span>
            <div class="cnm-vibe-pills-group" role="radiogroup" aria-label="Select Today's Study Pace">
                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'beast' ? 'is-active' : ''; ?>" id="cnmVibeBeast" data-vibe-mode="beast" role="radio" aria-checked="<?php echo $activeVibeMode === 'beast' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>><span>High Focus</span></button>
                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'flow' ? 'is-active' : ''; ?>" id="cnmVibeFlow" data-vibe-mode="flow" role="radio" aria-checked="<?php echo $activeVibeMode === 'flow' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>><span>Balanced</span></button>
                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'mvd' ? 'is-active' : ''; ?>" id="cnmVibeMvd" data-vibe-mode="mvd" role="radio" aria-checked="<?php echo $activeVibeMode === 'mvd' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>><span>Light Day</span></button>
            </div>
        </div>
    </div>
</div>
