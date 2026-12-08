<?php
/**
 * Template: Gamified Rank Arena, Weekly Cohort Leaderboards, Quests & Trophy Vault
 * Route: /dashboard/arena
 *
 * Security & Accessibility Guarantees:
 * - Zero raw OS emojis (inline crisp SVGs only).
 * - Full Obsidian Dark & Daylight Light mode contrast parity.
 * - Zero PII displayed (Callsign / Anonymous Scholar only; 1-click Solo Hide toggle).
 * - >= 44px touch targets and 0px horizontal overflow on 1440px, 390px, and 320px viewports.
 *
 * @var int   $studentId
 * @var bool  $isReadOnly
 * @var bool  $canUseGamified
 * @var array $summary
 */
if (!defined('ABSPATH')) {
    exit;
}

$callsign    = (string) ($summary['callsign'] ?? 'Quantum_Scholar');
$crest       = (string) ($summary['crest'] ?? 'nova');
$lvl         = is_array($summary['level_profile'] ?? null) ? $summary['level_profile'] : ['level' => 1, 'rank_title' => 'Cadet', 'total_xp' => 0, 'xp_in_level' => 0, 'xp_needed_for_level' => 250, 'level_progress_pct' => 0];
$streakDays  = (int) ($summary['streak_days'] ?? 0);
$freezeToks  = (int) ($summary['freeze_tokens'] ?? 0);
$multLabel   = (string) ($summary['multiplier']['label'] ?? '1.0x');
$momentum    = is_array($summary['momentum'] ?? null) ? $summary['momentum'] : ['xp_momentum_score' => 0, 'marks_reclaimed' => 0, 'estimated_rank_lift_spots' => 0, 'pillars' => []];
$lb          = is_array($summary['leaderboard'] ?? null) ? $summary['leaderboard'] : [];
$quests      = is_array($summary['quests'] ?? null) ? $summary['quests'] : ['daily' => [], 'weekly' => []];
$badges      = is_array($summary['badges'] ?? null) ? $summary['badges'] : [];
$recentXp    = is_array($summary['recent_xp'] ?? null) ? $summary['recent_xp'] : [];
$privacyMode = (string) ($lb['privacy_mode'] ?? 'callsign');
$restBase    = esc_url_raw(rest_url('cnm-dashboard/v1/arena'));
$restNonce   = wp_create_nonce('wp_rest');

// Visual Telemetry Hydration (strictly read-only on GET, safe fallback if engine method not loaded yet)
$arenaExamStr = strtoupper((string) ($lb['exam_track'] ?? ($lb['exam_label'] ?? '')));
if ($arenaExamStr === '' && function_exists('get_user_meta')) {
    $arenaExamStr = strtoupper((string) get_user_meta((int) $studentId, 'cnm_target_exam', true));
}
$arenaIsNeet = str_contains($arenaExamStr, 'NEET');
$arenaTelemetry = [];
try {
    $widgetReadSvc = function_exists('cnm_app')
        ? cnm_app(\CNM\Dashboard\Services\RewireRiseWidgetReadService::class)
        : new \CNM\Dashboard\Services\RewireRiseWidgetReadService();
    $arenaTelemetry = $widgetReadSvc->getArenaVisualTelemetry((int) $studentId, $arenaIsNeet);
} catch (\Throwable $e) {
    $arenaTelemetry = [];
}

// 1. Weekly League Rival Race Track Payload (rival-race-track)
$arenaLeagueTiers = [
    'bronze'   => ['label' => 'Bronze',   'order' => 1, 'promo_xp' => 150],
    'silver'   => ['label' => 'Silver',   'order' => 2, 'promo_xp' => 200],
    'gold'     => ['label' => 'Gold',     'order' => 3, 'promo_xp' => 250],
    'platinum' => ['label' => 'Platinum', 'order' => 4, 'promo_xp' => 300],
    'diamond'  => ['label' => 'Diamond',  'order' => 5, 'promo_xp' => 350],
    'titan'    => ['label' => 'Titan',    'order' => 6, 'promo_xp' => 400],
];
$arenaTierKey = strtolower((string) ($lb['league_tier'] ?? 'bronze'));
if (!isset($arenaLeagueTiers[$arenaTierKey])) {
    $arenaTierKey = 'bronze';
}
$arenaCurrentOrder = (int) $arenaLeagueTiers[$arenaTierKey]['order'];
$arenaDefaultPromo = (int) $arenaLeagueTiers[$arenaTierKey]['promo_xp'];
$arenaEntries = is_array($lb['entries'] ?? null) ? $lb['entries'] : [];
$arenaMyRank = (int) ($lb['my_rank'] ?? 0);
$arenaMyScore = max(0, (int) ($lb['my_metric'] ?? 0));
$arenaPromoCutoff = isset($arenaEntries[4]['metric_value'])
    ? max(50, (int) $arenaEntries[4]['metric_value'])
    : $arenaDefaultPromo;
$arenaLeaderScore = isset($arenaEntries[0]['metric_value'])
    ? (int) $arenaEntries[0]['metric_value']
    : $arenaPromoCutoff;
$arenaLeaderScore = max($arenaLeaderScore, $arenaPromoCutoff, $arenaMyScore, $arenaDefaultPromo);

$arenaRivals = [];
$arenaSeenRivals = [];
$pushRival = static function (array $entry) use (&$arenaRivals, &$arenaSeenRivals): void {
    if (!empty($entry['is_me'])) {
        return;
    }
    $lbl = trim((string) ($entry['callsign'] ?? ''));
    if ($lbl === '' || isset($arenaSeenRivals[$lbl]) || count($arenaRivals) >= 3) {
        return;
    }
    $arenaSeenRivals[$lbl] = true;
    $arenaRivals[] = [
        'label' => $lbl,
        'score' => max(0, (int) ($entry['metric_value'] ?? 0)),
    ];
};
if ($arenaMyRank > 1 && isset($arenaEntries[$arenaMyRank - 2]) && is_array($arenaEntries[$arenaMyRank - 2])) {
    $pushRival($arenaEntries[$arenaMyRank - 2]);
}
if (!empty($arenaEntries[0]) && is_array($arenaEntries[0])) {
    $pushRival($arenaEntries[0]);
}
if (!empty($arenaEntries[4]) && is_array($arenaEntries[4])) {
    $pushRival($arenaEntries[4]);
}
foreach ($arenaEntries as $ent) {
    if (count($arenaRivals) >= 3) {
        break;
    }
    if (is_array($ent)) {
        $pushRival($ent);
    }
}
$arenaRaceTrackPayload = [
    'myLabel'     => $callsign,
    'myScore'     => $arenaMyScore,
    'promoCutoff' => $arenaPromoCutoff,
    'leaderScore' => $arenaLeaderScore,
    'unit'        => 'XP',
    'rivals'      => $arenaRivals,
];
if ($arenaMyRank > 0 && $arenaMyRank <= 5) {
    $arenaRaceBadge = 'Top-5 Promotion Zone';
} elseif (!empty($lb['rival_gap'])) {
    $arenaRaceBadge = '+' . (int) $lb['rival_gap']['delta_needed'] . ' XP to Pass #' . (int) $lb['rival_gap']['target_rank'];
} else {
    $arenaRaceBadge = 'Top-5 Line: ' . number_format($arenaPromoCutoff) . ' XP';
}

// 2. 6-Tier League Ascension Constellation Payload (skill-constellation)
$arenaConstellationNodes = [];
foreach ($arenaLeagueTiers as $tKey => $tMeta) {
    if ($tMeta['order'] < $arenaCurrentOrder) {
        $nodeState = 'done';
        $nodeMeta = 'Cleared';
    } elseif ($tMeta['order'] === $arenaCurrentOrder) {
        $nodeState = 'active';
        $nodeMeta = 'Active League';
    } else {
        $nodeState = 'locked';
        $nodeMeta = $tMeta['promo_xp'] . '+ XP';
    }
    $arenaConstellationNodes[] = [
        'label' => $tMeta['label'],
        'state' => $nodeState,
        'meta'  => $nodeMeta,
    ];
}
$arenaConstellationPayload = [
    'nodes' => $arenaConstellationNodes,
];

// 3. 7-Day XP Output Column Chart Payload (vertical-bars, target 500 XP/day)
$arenaBars7d = [];
if (!empty($arenaTelemetry['daily_xp_7d']) && is_array($arenaTelemetry['daily_xp_7d'])) {
    foreach ($arenaTelemetry['daily_xp_7d'] as $dItem) {
        if (!is_array($dItem)) {
            continue;
        }
        $arenaBars7d[] = [
            'label' => (string) ($dItem['label'] ?? ($dItem['date'] ?? '')),
            'value' => max(0, (int) ($dItem['value'] ?? 0)),
        ];
    }
}
if (count($arenaBars7d) < 7) {
    $arenaBars7d = [];
    for ($dIdx = 6; $dIdx >= 0; $dIdx--) {
        $ts = strtotime("-{$dIdx} days");
        $arenaBars7d[] = [
            'label' => function_exists('wp_date') ? wp_date('D', $ts) : gmdate('D', $ts),
            'value' => 0,
        ];
    }
}
$arenaTotal7dXp = array_sum(array_column($arenaBars7d, 'value'));
$arenaBarsPayload = [
    'bars'   => $arenaBars7d,
    'target' => 500,
    'unit'   => 'XP',
    'accent' => 'gold',
];

// 4. 4-Pillar XP Split Donut Ring Payload (donut-ring)
$arenaDonutSlices = [];
if (!empty($arenaTelemetry['pillar_donut']) && is_array($arenaTelemetry['pillar_donut'])) {
    foreach ($arenaTelemetry['pillar_donut'] as $sl) {
        if (!is_array($sl)) {
            continue;
        }
        $arenaDonutSlices[] = [
            'label' => (string) ($sl['label'] ?? 'Pillar'),
            'value' => max(0, (int) ($sl['value'] ?? 0)),
            'color' => (string) ($sl['color'] ?? '#38BDF8'),
        ];
    }
}
if (count($arenaDonutSlices) < 4) {
    $mPillars = is_array($momentum['pillars'] ?? null) ? $momentum['pillars'] : [];
    $arenaDonutSlices = [
        ['label' => 'Learn',        'value' => max(0, (int) ($mPillars['learn']['capped_xp'] ?? 0)),      'color' => '#38BDF8'],
        ['label' => 'Practice',     'value' => max(0, (int) ($mPillars['practice']['capped_xp'] ?? 0)),   'color' => '#A78BFA'],
        ['label' => 'Focus & Plan', 'value' => max(0, (int) ($mPillars['focus_plan']['capped_xp'] ?? 0)), 'color' => '#F2B84B'],
        ['label' => 'Bugs & Mocks', 'value' => max(0, (int) ($mPillars['bugs_mocks']['capped_xp'] ?? 0)), 'color' => '#34D399'],
    ];
}
$arenaTotal14dXp = isset($arenaTelemetry['total_14d_xp'])
    ? max(0, (int) $arenaTelemetry['total_14d_xp'])
    : max(0, (int) ($momentum['raw_14d_xp'] ?? array_sum(array_column($arenaDonutSlices, 'value'))));
$arenaDonutPayload = [
    'centerValue' => number_format($arenaTotal14dXp),
    'centerLabel' => '14d XP',
    'slices'      => $arenaDonutSlices,
];

$renderCrestSvg = static function (string $key): string {
    return match ($key) {
        'crown'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 18h20L20 7l-5 5-3-7-3 7-5-5-2 11z"/></svg>',
        'shield'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        'quantum' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(45 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(-45 12 12)"/></svg>',
        'apex'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 22 20 2 20 12 2"/></svg>',
        default   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
    };
};
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/arena-widgets.css', 'cnm-arena-widgets');
}
?>

<div class="cnm-arena-wrap" id="cnmRankArenaRoot" data-rest-base="<?php echo esc_attr($restBase); ?>" data-nonce="<?php echo esc_attr($restNonce); ?>">
    <?php if (!$canUseGamified): ?>
        <div class="cnm-gamified-preview-banner" role="status">
            <div class="cnm-gamified-preview-banner__copy">
                <strong>Unlock Full Rank Arena &amp; Weekly Leagues</strong>
                <span>Start your 7-Day Free Trial to compete in live <?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> weekly pods, claim XP quests, and unlock adaptive study music.</span>
            </div>
            <div class="cnm-gamified-preview-banner__actions">
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade?source=arena')); ?>" class="cnm-gamified-preview-banner__cta">Start 7-Day Free Trial &rarr;</a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Hero Operator Banner -->
    <section class="cnm-arena-hero" aria-label="Operator Arena Overview">
        <div>
            <div class="cnm-arena-eyebrow"><?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> COHORT · <?php echo esc_html((string) ($lb['league_label'] ?? 'Bronze League')); ?> · <?php echo esc_html((string) ($lb['countdown_label'] ?? 'Weekly Reset Monday')); ?></div>
            <h1 class="cnm-arena-title"><?php echo esc_html($callsign); ?> <span class="cnm-xp-badge-pill">LVL <?php echo (int) $lvl['level']; ?> · <?php echo esc_html((string) $lvl['rank_title']); ?></span></h1>
            <p class="cnm-arena-sub">
                Every verified lesson, focus block, practice drill, and squashed mistake earns XP that climbs your weekly pod AND powers your 14-day Projected Rank Momentum.
            </p>
            <div class="cnm-arena-kpis">
                <div class="cnm-arena-kpi">
                    <span class="cnm-arena-kpi__lbl">Total XP</span>
                    <span class="cnm-arena-kpi__val" id="cnmArenaTotalXp"><?php echo esc_html(number_format((int) $lvl['total_xp'])); ?></span>
                </div>
                <div class="cnm-arena-kpi">
                    <span class="cnm-arena-kpi__lbl">Streak Power</span>
                    <span class="cnm-arena-kpi__val"><?php echo (int) $streakDays; ?>d · <?php echo esc_html($multLabel); ?></span>
                </div>
                <div class="cnm-arena-kpi">
                    <span class="cnm-arena-kpi__lbl">Rank Momentum</span>
                    <span class="cnm-arena-kpi__val"><?php echo (int) ($momentum['xp_momentum_score'] ?? 0); ?>/100</span>
                </div>
                <div class="cnm-arena-kpi">
                    <span class="cnm-arena-kpi__lbl">Marks Reclaimed</span>
                    <span class="cnm-arena-kpi__val">+<?php echo (int) ($momentum['marks_reclaimed'] ?? 0); ?></span>
                </div>
            </div>
        </div>

        <!-- Privacy-Safe Identity & Callsign Customizer -->
        <div class="cnm-arena-card cnm-u-m-0">
            <h2>Operator Identity &amp; Privacy</h2>
            <p class="cnm-arena-desc">Only your Callsign or Anonymous handle is ever shown on cohort leaderboards.</p>
            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                <input type="text" id="cnmArenaCallsignInput" value="<?php echo esc_attr($callsign); ?>" maxlength="22" aria-label="Arena Callsign" <?php disabled($isReadOnly); ?> class="cnm-u-minh-44 cnm-pad-btn-sm cnm-radius-ctrl cnm-border cnm-bg-inset cnm-text-inherit cnm-u-font-bold">
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <select id="cnmArenaPrivacySelect" aria-label="Leaderboard Visibility" <?php disabled($isReadOnly); ?> class="cnm-flex-1 cnm-u-minh-44 cnm-pad-btn-sm cnm-radius-ctrl cnm-border cnm-bg-elevated cnm-u-color-primary cnm-u-font-semi">
                        <option value="callsign" <?php selected($privacyMode, 'callsign'); ?>>Show Callsign</option>
                        <option value="anonymous" <?php selected($privacyMode, 'anonymous'); ?>>Anonymous Scholar</option>
                        <option value="hidden" <?php selected($privacyMode, 'hidden'); ?>>Solo Mode (Hide Me)</option>
                    </select>
                    <button type="button" id="cnmArenaSaveIdentityBtn" class="cnm-quest-btn" <?php disabled($isReadOnly); ?>>Save Identity</button>
                </div>
                <div id="cnmArenaIdentityStatus" role="status" aria-live="polite" class="cnm-fs-sm cnm-u-text-success cnm-min-h-touch"></div>
            </div>
        </div>
    </section>

    <!-- Board Switcher Tabs -->
    <div class="cnm-arena-tabs" role="tablist" aria-label="Leaderboard Categories">
        <button type="button" class="cnm-arena-tab is-active" role="tab" aria-selected="true" data-arena-board="weekly_xp">Weekly League (XP)</button>
        <button type="button" class="cnm-arena-tab" role="tab" aria-selected="false" data-arena-board="focus_minutes">Focus Champions (Mins)</button>
        <button type="button" class="cnm-arena-tab" role="tab" aria-selected="false" data-arena-board="bugs_squashed">Bug Hunters (Fixed)</button>
        <button type="button" class="cnm-arena-tab" role="tab" aria-selected="false" data-arena-board="streak_days">Streak Guardians (Days)</button>
    </div>

    <div class="cnm-arena-grid">
        <!-- Left Column: Live Weekly Cohort Leaderboard Pod -->
        <div>
            <section class="cnm-arena-card" aria-label="Weekly League Pod">
                <?php
                $arenaCohortUnlocked = !empty($lb['cohort_unlocked']);
                $arenaCohortActive   = (int) ($lb['active_cohort_size'] ?? 0);
                $arenaCohortMin      = (int) ($lb['min_cohort_size'] ?? 30);
                $arenaThresholdNotice = (string) ($lb['threshold_notice'] ?? sprintf('Cohort rankings unlock once %d active %s students participate this week (%d / %d active).', $arenaCohortMin, strtoupper((string) ($lb['exam_label'] ?? 'JEE')), $arenaCohortActive, $arenaCohortMin));
                ?>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-mb-2">
                    <div>
                        <h2 id="cnmArenaBoardHeading"><?php echo esc_html((string) ($lb['league_label'] ?? 'Bronze League')); ?> · <?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> Pod</h2>
                        <p class="cnm-arena-desc cnm-u-mb-0">Top 5 advance to the next league Monday 00:00 IST. Fresh weekly pods keep competition fair for everyone.</p>
                    </div>
                    <?php if ($arenaCohortUnlocked && !empty($lb['rival_gap'])): ?>
                        <span class="cnm-xp-badge-pill">+<?php echo (int) $lb['rival_gap']['delta_needed']; ?> to pass <?php echo esc_html((string) $lb['rival_gap']['target_callsign']); ?></span>
                    <?php endif; ?>
                </div>

                <!-- Weekly League Rival Race Track (Strictly Gamified Mode Only, shown when cohort >= 30) -->
                <div class="cnm-gchart-card cnm-gamified-only cnm-arena-inline-chart" id="cnmArenaRivalRaceCard" <?php echo $arenaCohortUnlocked ? '' : 'hidden'; ?>>
                    <div class="cnm-gchart-head">
                        <span class="cnm-gchart-eyebrow">WEEKLY LEAGUE RIVAL RACE TRACK</span>
                        <span class="cnm-gchart-badge" id="cnmArenaRaceBadge"><?php echo esc_html($arenaRaceBadge); ?></span>
                    </div>
                    <div class="cnm-gchart-mount"
                         id="cnmArenaRaceTrackMount"
                         data-cnm-chart="rival-race-track"
                         data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($arenaRaceTrackPayload)); ?>"
                         aria-label="Weekly League Rival Race Track">
                    </div>
                </div>

                <div id="cnmArenaLeaderboardList">
                    <?php if (!$arenaCohortUnlocked): ?>
                        <div class="cnm-arena-threshold-notice cnm-p-5 cnm-border-dashed cnm-radius-md cnm-u-text-center cnm-u-color-secondary cnm-fs-md cnm-leading-normal">
                            <div class="cnm-u-font-bold cnm-u-color-primary cnm-u-mb-1">Cohort Leaderboard Locked (&lt; <?php echo (int) $arenaCohortMin; ?> Active Students)</div>
                            <div><?php echo esc_html($arenaThresholdNotice); ?></div>
                        </div>
                    <?php elseif (empty($lb['entries'])): ?>
                        <div class="cnm-p-5 cnm-u-text-center cnm-u-color-muted cnm-fs-md">
                            Complete your first Focus Reactor block, Lesson Mission, or Bug Squash this week to enter your live <?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> Pod!
                        </div>
                    <?php else: ?>
                        <?php foreach ($lb['entries'] as $row): ?>
                            <div class="cnm-lb-row<?php echo !empty($row['is_me']) ? ' is-me' : ''; ?><?php echo (($row['zone'] ?? '') === 'promotion') ? ' is-promo' : ''; ?>">
                                <div class="cnm-lb-left">
                                    <span class="cnm-lb-rank">#<?php echo (int) $row['rank']; ?></span>
                                    <span class="cnm-lb-crest" aria-hidden="true"><?php echo $renderCrestSvg((string) ($row['crest'] ?? 'nova')); ?></span>
                                    <div class="cnm-min-w-0">
                                        <div class="cnm-lb-name"><?php echo esc_html((string) $row['callsign']); ?><?php echo !empty($row['is_me']) ? ' (You)' : ''; ?></div>
                                        <div class="cnm-lb-meta">LVL <?php echo (int) $row['level']; ?> · <?php echo esc_html((string) $row['rank_title']); ?><?php echo (($row['zone'] ?? '') === 'promotion') ? ' · Promotion Zone' : ''; ?></div>
                                    </div>
                                </div>
                                <div class="cnm-lb-score"><?php echo esc_html(number_format((int) $row['metric_value'])); ?> XP</div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- 6-Tier League Ascension Constellation (Strictly Gamified Mode Only) -->
            <section class="cnm-gchart-card cnm-gamified-only cnm-arena-constellation-card" id="cnmArenaLeagueConstellation" aria-label="6-Tier League Ascension Constellation">
                <div class="cnm-gchart-head">
                    <span class="cnm-gchart-eyebrow">6-TIER LEAGUE ASCENSION CONSTELLATION</span>
                    <span class="cnm-gchart-badge"><?php echo esc_html((string) ($lb['league_label'] ?? 'Bronze League')); ?> · Tier <?php echo (int) $arenaCurrentOrder; ?>/6</span>
                </div>
                <div class="cnm-gchart-mount"
                     data-cnm-chart="skill-constellation"
                     data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($arenaConstellationPayload)); ?>"
                     aria-label="6-Tier League Ascension Constellation">
                </div>
            </section>

            <!-- Balanced XP Momentum -> Projected Rank Breakdown -->
            <section class="cnm-arena-card" aria-label="XP Contribution to Projected Rank">
                <h2>How Your XP Drives Projected Rank</h2>
                <p class="cnm-arena-desc">14-Day Balanced Momentum (15% trajectory pillar) caps each pillar at 35% so well-rounded study beats spam. Raw mock scores remain untouched and honest.</p>
                <div class="cnm-gchart-grid cnm-gamified-only cnm-arena-rank-charts" id="cnmArenaRankCharts" aria-label="7-Day XP Output and 4-Pillar XP Split">
                    <div class="cnm-gchart-card cnm-gamified-only">
                        <div class="cnm-gchart-head">
                            <span class="cnm-gchart-eyebrow">7-DAY XP OUTPUT</span>
                            <span class="cnm-gchart-badge">+<?php echo esc_html(number_format($arenaTotal7dXp)); ?> XP · 500/d Goal</span>
                        </div>
                        <div class="cnm-gchart-mount"
                             data-cnm-chart="vertical-bars"
                             data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($arenaBarsPayload)); ?>"
                             aria-label="7-Day XP Output Column Chart">
                        </div>
                    </div>

                    <div class="cnm-gchart-card cnm-gamified-only">
                        <div class="cnm-gchart-head">
                            <span class="cnm-gchart-eyebrow">4-PILLAR XP SPLIT</span>
                            <span class="cnm-gchart-badge">35% Pillar Cap</span>
                        </div>
                        <div class="cnm-gchart-mount"
                             data-cnm-chart="donut-ring"
                             data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($arenaDonutPayload)); ?>"
                             aria-label="4-Pillar XP Split Donut Ring">
                        </div>
                    </div>
                </div>
                <?php
                $pillarLabels = [
                    'learn'      => 'Concept Forge (Lessons)',
                    'practice'   => 'Training Arena (Drills & Duels)',
                    'focus_plan' => 'Focus Reactor & Daily Quests',
                    'bugs_mocks' => 'Bug Tracker & Boss Mocks',
                ];
                $pillars = is_array($momentum['pillars'] ?? null) ? $momentum['pillars'] : [];
                foreach ($pillarLabels as $pKey => $pTitle):
                    $pInfo = is_array($pillars[$pKey] ?? null) ? $pillars[$pKey] : ['capped_xp' => 0, 'cap_limit' => 2450, 'fill_pct' => 0];
                ?>
                    <div class="cnm-pillar-row">
                        <div class="cnm-pillar-head">
                            <span><?php echo esc_html($pTitle); ?></span>
                            <span><?php echo (int) $pInfo['capped_xp']; ?> / <?php echo (int) $pInfo['cap_limit']; ?> XP</span>
                        </div>
                        <div class="cnm-pillar-bar">
                            <div class="cnm-pillar-fill" style="width: <?php echo max(2, min(100, (int) $pInfo['fill_pct'])); ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="cnm-u-mt-3 cnm-fs-md cnm-u-text-success cnm-u-font-bold">
                    Estimated Trajectory Boost: +<?php echo (int) ($momentum['estimated_rank_lift_spots'] ?? 0); ?> projected spots · Freeze Tokens Banked: <?php echo (int) $freezeToks; ?>
                </div>
            </section>
        </div>

        <!-- Right Column: Active Quests & SVG Badges Showcase -->
        <div>
            <section class="cnm-arena-card" aria-label="Daily and Weekly Quests">
                <h2>Active Quests &amp; Bounties</h2>
                <p class="cnm-arena-desc">Complete real study milestones and claim bonus XP chests.</p>
                <?php foreach (array_merge($quests['daily'] ?? [], $quests['weekly'] ?? []) as $q):
                    $qCur = max(0, (int) ($q['current_count'] ?? 0));
                    $qTgt = max(1, (int) ($q['target_count'] ?? 1));
                    $qClaimed = (($q['status'] ?? '') === 'claimed');
                    $qReady = $qClaimed || !empty($q['claimable']) || ($qCur >= $qTgt);
                    $qScope = (string) ($q['scope'] ?? 'daily');
                    $qAccent = $qReady ? 'emerald' : (($qScope === 'weekly') ? 'violet' : 'cyan');
                    $qBarLabel = $qClaimed ? 'Claimed' : ($qReady ? 'Complete' : ($qCur . ' / ' . $qTgt . ' Done'));
                    $qBarPayload = [
                        'value'    => min($qTgt, $qCur),
                        'max'      => $qTgt,
                        'segments' => 10,
                        'label'    => $qBarLabel,
                        'unit'     => '',
                        'accent'   => $qAccent,
                    ];
                ?>
                    <div class="cnm-quest-row">
                        <div class="cnm-min-w-0 cnm-flex-min-sm">
                            <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: <?php echo ($qScope === 'weekly') ? '#A78BFA' : '#38BDF8'; ?>;"><?php echo esc_html(strtoupper($qScope)); ?> QUEST · +<?php echo (int) $q['reward_xp']; ?> XP</div>
                            <div class="cnm-fs-md cnm-u-font-bold cnm-my-1"><?php echo esc_html((string) $q['title']); ?></div>
                            <div class="cnm-fs-sm cnm-u-color-muted"><?php echo (int) $qCur; ?> / <?php echo (int) $qTgt; ?> completed</div>
                            <div class="cnm-gchart-mount cnm-quest-segbar cnm-gamified-only"
                                 data-cnm-chart="segmented-xp-bar"
                                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($qBarPayload)); ?>"
                                 aria-label="<?php echo esc_attr((string) $q['title'] . ' progress ' . $qCur . ' of ' . $qTgt); ?>">
                            </div>
                        </div>
                        <?php if ($qClaimed): ?>
                            <button type="button" class="cnm-quest-btn" disabled>Claimed</button>
                        <?php elseif (!empty($q['claimable']) && !$isReadOnly): ?>
                            <button type="button" class="cnm-quest-btn" data-claim-quest="<?php echo esc_attr((string) $q['quest_key']); ?>" data-claim-scope="<?php echo esc_attr($qScope); ?>">Claim +<?php echo (int) $q['reward_xp']; ?> XP</button>
                        <?php else: ?>
                            <button type="button" class="cnm-quest-btn" disabled>In Progress</button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>

            <section class="cnm-arena-card" aria-label="Trophy Vault Badges">
                <h2>Trophy Vault &amp; Badges</h2>
                <p class="cnm-arena-desc">Earned through authentic study consistency, bug hunting, and mock stamina.</p>
                <div class="cnm-badge-grid">
                    <?php foreach ($badges as $b): ?>
                        <div class="cnm-badge-tile<?php echo !empty($b['unlocked']) ? ' is-unlocked' : ''; ?>">
                            <div class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-u-text-gold cnm-mb-1"><?php echo !empty($b['unlocked']) ? 'UNLOCKED' : 'LOCKED'; ?> · <?php echo esc_html(strtoupper((string) $b['tier'])); ?></div>
                            <div class="cnm-fs-md cnm-fw-extrabold cnm-mb-1"><?php echo esc_html((string) $b['title']); ?></div>
                            <div class="cnm-fs-xs cnm-u-color-muted"><?php echo esc_html((string) $b['desc']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
</div>

<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/arena-widgets.js', 'cnm-arena-widgets', [], true);
}
?>
