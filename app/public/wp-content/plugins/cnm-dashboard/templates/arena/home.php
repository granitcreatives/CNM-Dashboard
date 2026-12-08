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
    $arenaXpEngineClass = '\\CNM\\Dashboard\\Services\\Gamification\\UnifiedXPEngine';
    if (class_exists($arenaXpEngineClass)) {
        global $wpdb;
        $arenaXpEngine = new $arenaXpEngineClass($wpdb);
        if (method_exists($arenaXpEngine, 'getVisualTelemetry')) {
            $arenaTelemetry = (array) $arenaXpEngine->getVisualTelemetry((int) $studentId, $arenaIsNeet);
        }
    }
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
?>
<style>
.cnm-arena-wrap { width: 100%; max-width: 1100px; margin: 0 auto; padding: 18px 20px 104px; box-sizing: border-box; }
.cnm-arena-hero { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 16px; padding: 22px; border-radius: 16px; background: radial-gradient(circle at top right, rgba(56, 189, 248, 0.16), transparent 55%), rgba(13, 24, 44, 0.92); border: 1px solid rgba(242, 184, 75, 0.3); margin-bottom: 20px; }
.cnm-arena-hero > div, .cnm-arena-grid > div { min-width: 0; }
.cnm-arena-eyebrow { font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #38BDF8; margin-bottom: 6px; }
.cnm-arena-title { margin: 0 0 6px; font-size: clamp(22px, 2.8vw, 30px); font-weight: 800; color: #F4F7FC; }
.cnm-arena-sub { margin: 0 0 14px; font-size: 14px; color: #9FB0C7; line-height: 1.55; }
.cnm-arena-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.cnm-arena-kpi { padding: 12px; border-radius: 12px; background: rgba(9, 17, 31, 0.65); border: 1px solid rgba(148, 163, 184, 0.18); min-width: 0; }
.cnm-arena-kpi__lbl { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #94A3B8; margin-bottom: 4px; }
.cnm-arena-kpi__val { font-size: 19px; font-weight: 900; font-variant-numeric: tabular-nums; color: #F4F7FC; }
.cnm-arena-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.cnm-arena-tab { min-height: 44px; padding: 8px 16px; border-radius: 10px; border: 1px solid #263954; background: #111A2B; color: #CBD5E1; font-size: 13px; font-weight: 700; cursor: pointer; }
.cnm-arena-tab.is-active { background: rgba(242, 184, 75, 0.18); border-color: #F2B84B; color: #F8D47C; }
.cnm-arena-grid { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.cnm-arena-card { padding: 18px 20px; border-radius: 14px; background: #111A2B; border: 1px solid #23354E; margin-bottom: 16px; min-width: 0; box-sizing: border-box; }
.cnm-arena-card h2 { margin: 0 0 4px; font-size: 17px; font-weight: 800; color: #F4F7FC; }
.cnm-arena-card p.cnm-arena-desc { margin: 0 0 14px; font-size: 13px; color: #9FB0C7; }
.cnm-arena-inline-chart { margin: 12px 0 14px; }
.cnm-arena-constellation-card { margin-bottom: 16px; }
.cnm-arena-rank-charts { margin: 12px 0 16px; }
.cnm-quest-segbar { margin-top: 8px; width: 100%; min-width: 0; }
.cnm-lb-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 12px; border-radius: 10px; border: 1px solid rgba(148, 163, 184, 0.15); background: rgba(9, 17, 31, 0.5); margin-bottom: 8px; }
.cnm-lb-row.is-me { border-color: #F2B84B; background: rgba(242, 184, 75, 0.12); }
.cnm-lb-row.is-promo { border-left: 3px solid #34D399; }
.cnm-lb-rank { width: 32px; text-align: center; font-weight: 900; font-variant-numeric: tabular-nums; color: #F2B84B; }
.cnm-lb-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
.cnm-lb-crest { width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; background: rgba(56, 189, 248, 0.14); color: #38BDF8; flex-shrink: 0; }
.cnm-lb-name { font-size: 13.5px; font-weight: 700; color: #F4F7FC; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cnm-lb-meta { font-size: 11.5px; color: #94A3B8; }
.cnm-lb-score { font-size: 14px; font-weight: 800; font-variant-numeric: tabular-nums; color: #34D399; white-space: nowrap; }
.cnm-quest-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px; border-radius: 10px; border: 1px solid rgba(148, 163, 184, 0.18); background: rgba(9, 17, 31, 0.45); margin-bottom: 10px; }
.cnm-quest-btn { min-height: 44px; padding: 6px 14px; border-radius: 8px; border: none; background: #F2B84B; color: #09111F; font-size: 12.5px; font-weight: 800; cursor: pointer; }
.cnm-quest-btn:disabled { background: #1E293B; color: #64748B; cursor: default; }
.cnm-badge-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.cnm-badge-tile { padding: 12px; border-radius: 10px; border: 1px solid rgba(148, 163, 184, 0.16); background: rgba(9, 17, 31, 0.45); opacity: 0.58; }
.cnm-badge-tile.is-unlocked { opacity: 1; border-color: rgba(242, 184, 75, 0.48); background: rgba(242, 184, 75, 0.08); }
.cnm-pillar-row { margin-bottom: 10px; }
.cnm-pillar-head { display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px; }
.cnm-pillar-bar { height: 8px; border-radius: 999px; background: rgba(148, 163, 184, 0.18); overflow: hidden; }
.cnm-pillar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #F2B84B, #34D399); }
html[data-cnm-theme="light"] .cnm-arena-hero,
html[data-cnm-theme="light"] .cnm-arena-card { background: #FFFFFF; border-color: #E2E8F0; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-arena-title,
html[data-cnm-theme="light"] .cnm-arena-card h2,
html[data-cnm-theme="light"] .cnm-arena-kpi__val,
html[data-cnm-theme="light"] .cnm-lb-name,
html[data-cnm-theme="light"] .cnm-pillar-head { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-arena-sub,
html[data-cnm-theme="light"] .cnm-arena-card p.cnm-arena-desc,
html[data-cnm-theme="light"] .cnm-lb-meta { color: #475569; }
html[data-cnm-theme="light"] .cnm-arena-kpi,
html[data-cnm-theme="light"] .cnm-lb-row,
html[data-cnm-theme="light"] .cnm-quest-row,
html[data-cnm-theme="light"] .cnm-badge-tile { background: #F8FAFC; border-color: #E2E8F0; }
html[data-cnm-theme="light"] .cnm-arena-tab { background: #F1F5F9; border-color: #CBD5E1; color: #334155; }
html[data-cnm-theme="light"] .cnm-arena-tab.is-active { background: #FEF3C7; border-color: #F59E0B; color: #92400E; }
html[data-cnm-theme="light"] #cnmArenaCallsignInput,
html[data-cnm-theme="light"] #cnmArenaPrivacySelect { background: #F8FAFC !important; color: #0F172A !important; border-color: #CBD5E1 !important; }
html[data-cnm-theme="light"] .cnm-quest-btn:disabled { background: #E2E8F0; color: #475569; }
@media (max-width: 960px) {
    .cnm-arena-hero, .cnm-arena-grid { grid-template-columns: 1fr; }
    .cnm-arena-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 520px) {
    .cnm-arena-wrap { padding: 14px 12px 92px; }
    .cnm-arena-card { padding: 14px; }
    .cnm-arena-hero { padding: 16px 14px; }
    .cnm-badge-grid { grid-template-columns: 1fr; }
}
</style>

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
        <div class="cnm-arena-card" style="margin: 0;">
            <h2>Operator Identity &amp; Privacy</h2>
            <p class="cnm-arena-desc">Only your Callsign or Anonymous handle is ever shown on cohort leaderboards.</p>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <input type="text" id="cnmArenaCallsignInput" value="<?php echo esc_attr($callsign); ?>" maxlength="22" aria-label="Arena Callsign" style="min-height: 44px; padding: 8px 12px; border-radius: 8px; border: 1px solid #334155; background: rgba(9,17,31,0.6); color: inherit; font-weight: 700;" <?php disabled($isReadOnly); ?>>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <select id="cnmArenaPrivacySelect" aria-label="Leaderboard Visibility" style="flex: 1; min-height: 44px; padding: 8px 10px; border-radius: 8px; border: 1px solid #334155; background: #0F1A2E; color: #F4F7FC; font-weight: 600;" <?php disabled($isReadOnly); ?>>
                        <option value="callsign" <?php selected($privacyMode, 'callsign'); ?>>Show Callsign</option>
                        <option value="anonymous" <?php selected($privacyMode, 'anonymous'); ?>>Anonymous Scholar</option>
                        <option value="hidden" <?php selected($privacyMode, 'hidden'); ?>>Solo Mode (Hide Me)</option>
                    </select>
                    <button type="button" id="cnmArenaSaveIdentityBtn" class="cnm-quest-btn" <?php disabled($isReadOnly); ?>>Save Identity</button>
                </div>
                <div id="cnmArenaIdentityStatus" role="status" aria-live="polite" style="font-size: 12px; color: #34D399; min-height: 16px;"></div>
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
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                    <div>
                        <h2 id="cnmArenaBoardHeading"><?php echo esc_html((string) ($lb['league_label'] ?? 'Bronze League')); ?> · <?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> Pod</h2>
                        <p class="cnm-arena-desc" style="margin-bottom: 0;">Top 5 advance to the next league Monday 00:00 IST. Fresh weekly pods keep competition fair for everyone.</p>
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
                        <div class="cnm-arena-threshold-notice" style="padding: 20px; border: 1px dashed rgba(148,163,184,0.3); border-radius: 10px; text-align: center; color: #CBD5E1; font-size: 13.5px; line-height: 1.5;">
                            <div style="font-weight: 700; color: #F4F7FC; margin-bottom: 4px;">Cohort Leaderboard Locked (&lt; <?php echo (int) $arenaCohortMin; ?> Active Students)</div>
                            <div><?php echo esc_html($arenaThresholdNotice); ?></div>
                        </div>
                    <?php elseif (empty($lb['entries'])): ?>
                        <div style="padding: 20px; text-align: center; color: #94A3B8; font-size: 13.5px;">
                            Complete your first Focus Reactor block, Lesson Mission, or Bug Squash this week to enter your live <?php echo esc_html((string) ($lb['exam_label'] ?? 'JEE')); ?> Pod!
                        </div>
                    <?php else: ?>
                        <?php foreach ($lb['entries'] as $row): ?>
                            <div class="cnm-lb-row<?php echo !empty($row['is_me']) ? ' is-me' : ''; ?><?php echo (($row['zone'] ?? '') === 'promotion') ? ' is-promo' : ''; ?>">
                                <div class="cnm-lb-left">
                                    <span class="cnm-lb-rank">#<?php echo (int) $row['rank']; ?></span>
                                    <span class="cnm-lb-crest" aria-hidden="true"><?php echo $renderCrestSvg((string) ($row['crest'] ?? 'nova')); ?></span>
                                    <div style="min-width: 0;">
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
                <div style="margin-top: 12px; font-size: 13px; color: #34D399; font-weight: 700;">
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
                        <div style="min-width: 0; flex: 1 1 180px;">
                            <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: <?php echo ($qScope === 'weekly') ? '#A78BFA' : '#38BDF8'; ?>;"><?php echo esc_html(strtoupper($qScope)); ?> QUEST · +<?php echo (int) $q['reward_xp']; ?> XP</div>
                            <div style="font-size: 13.5px; font-weight: 700; margin: 2px 0;"><?php echo esc_html((string) $q['title']); ?></div>
                            <div style="font-size: 12px; color: #94A3B8;"><?php echo (int) $qCur; ?> / <?php echo (int) $qTgt; ?> completed</div>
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
                            <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #F2B84B; margin-bottom: 3px;"><?php echo !empty($b['unlocked']) ? 'UNLOCKED' : 'LOCKED'; ?> · <?php echo esc_html(strtoupper((string) $b['tier'])); ?></div>
                            <div style="font-size: 13.5px; font-weight: 800; margin-bottom: 3px;"><?php echo esc_html((string) $b['title']); ?></div>
                            <div style="font-size: 11.5px; color: #94A3B8;"><?php echo esc_html((string) $b['desc']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var root = document.getElementById('cnmRankArenaRoot');
    if (!root) return;
    var restBase = root.getAttribute('data-rest-base') || '/wp-json/cnm-dashboard/v1/arena';
    var nonce = root.getAttribute('data-nonce') || (window.wpApiSettings && window.wpApiSettings.nonce) || '';

    function unitLabel(board) {
        if (board === 'focus_minutes') return ' mins';
        if (board === 'bugs_squashed') return ' bugs';
        if (board === 'streak_days') return ' days';
        return ' XP';
    }

    function renderBoardRows(lb, board) {
        var list = document.getElementById('cnmArenaLeaderboardList');
        if (!list) return;
        list.textContent = '';
        var entries = (lb && Array.isArray(lb.entries)) ? lb.entries : [];
        if (lb && !lb.cohort_unlocked) {
            var noticeWrap = document.createElement('div');
            noticeWrap.className = 'cnm-arena-threshold-notice';
            noticeWrap.style.cssText = 'padding:20px;border:1px dashed rgba(148,163,184,0.3);border-radius:10px;text-align:center;color:#CBD5E1;font-size:13.5px;line-height:1.5;';
            var titleEl = document.createElement('div');
            titleEl.style.cssText = 'font-weight:700;color:#F4F7FC;margin-bottom:4px;';
            titleEl.textContent = 'Cohort Leaderboard Locked (< ' + Number(lb.min_cohort_size || 30) + ' Active Students)';
            var bodyEl = document.createElement('div');
            bodyEl.textContent = lb.threshold_notice || 'Cohort rankings unlock once 30 active students participate this week.';
            noticeWrap.appendChild(titleEl);
            noticeWrap.appendChild(bodyEl);
            list.appendChild(noticeWrap);
            return;
        }
        if (!entries.length) {
            var empty = document.createElement('div');
            empty.style.cssText = 'padding:20px;text-align:center;color:#94A3B8;font-size:13.5px;';
            empty.textContent = 'Complete your first verified action this week to appear on this board.';
            list.appendChild(empty);
            return;
        }
        var suffix = unitLabel(board);
        entries.forEach(function (r) {
            var row = document.createElement('div');
            row.className = 'cnm-lb-row' + (r.is_me ? ' is-me' : '') + (r.zone === 'promotion' ? ' is-promo' : '');

            var left = document.createElement('div');
            left.className = 'cnm-lb-left';

            var rk = document.createElement('span');
            rk.className = 'cnm-lb-rank';
            rk.textContent = '#' + r.rank;

            var info = document.createElement('div');
            var nm = document.createElement('div');
            nm.className = 'cnm-lb-name';
            nm.textContent = String(r.callsign || 'Scholar') + (r.is_me ? ' (You)' : '');
            var mt = document.createElement('div');
            mt.className = 'cnm-lb-meta';
            mt.textContent = 'LVL ' + r.level + ' · ' + r.rank_title + (r.zone === 'promotion' ? ' · Promotion Zone' : '');
            info.appendChild(nm);
            info.appendChild(mt);

            left.appendChild(rk);
            left.appendChild(info);

            var sc = document.createElement('div');
            sc.className = 'cnm-lb-score';
            sc.textContent = Number(r.metric_value || 0).toLocaleString() + suffix;

            row.appendChild(left);
            row.appendChild(sc);
            list.appendChild(row);
        });
    }

    function unitShort(board) {
        if (board === 'focus_minutes') return 'mins';
        if (board === 'bugs_squashed') return 'bugs';
        if (board === 'streak_days') return 'days';
        return 'XP';
    }

    function updateRaceTrack(lb, board) {
        var card = document.getElementById('cnmArenaRivalRaceCard');
        var mount = document.getElementById('cnmArenaRaceTrackMount');
        if (!lb || !lb.cohort_unlocked) {
            if (card) card.hidden = true;
            return;
        }
        if (card) card.hidden = false;
        if (!mount) return;
        var entries = Array.isArray(lb.entries) ? lb.entries : [];
        var unit = unitShort(board);
        var myScore = Math.max(0, Number(lb.my_metric || 0));
        var myRank = Number(lb.my_rank || 0);
        var myEntry = entries.find(function (e) { return e && e.is_me; });
        var inputEl = document.getElementById('cnmArenaCallsignInput');
        var myLabel = (myEntry && myEntry.callsign) ? String(myEntry.callsign) : ((inputEl && inputEl.value) ? String(inputEl.value) : 'You');
        var defaultPromo = (board === 'weekly_xp') ? 150 : ((board === 'focus_minutes') ? 120 : 5);
        var promoCutoff = (entries.length >= 5 && entries[4]) ? Math.max(1, Number(entries[4].metric_value || defaultPromo)) : defaultPromo;
        var leaderScore = (entries.length > 0 && entries[0]) ? Number(entries[0].metric_value || promoCutoff) : promoCutoff;
        leaderScore = Math.max(leaderScore, promoCutoff, myScore, 1);

        var rivals = [];
        var seen = {};
        function pushRival(ent) {
            if (!ent || ent.is_me || rivals.length >= 3) return;
            var nm = String(ent.callsign || '').trim();
            if (!nm || seen[nm]) return;
            seen[nm] = true;
            rivals.push({ label: nm, score: Math.max(0, Number(ent.metric_value || 0)) });
        }
        if (myRank > 1 && entries[myRank - 2]) pushRival(entries[myRank - 2]);
        if (entries[0]) pushRival(entries[0]);
        if (entries[4]) pushRival(entries[4]);
        entries.forEach(pushRival);

        mount.setAttribute('data-cnm-chart-data', JSON.stringify({
            myLabel: myLabel,
            myScore: myScore,
            promoCutoff: promoCutoff,
            leaderScore: leaderScore,
            unit: unit,
            rivals: rivals
        }));

        var badge = document.getElementById('cnmArenaRaceBadge');
        if (badge) {
            if (myRank > 0 && myRank <= 5) {
                badge.textContent = 'Top-5 Promotion Zone';
            } else if (lb.rival_gap && lb.rival_gap.delta_needed) {
                badge.textContent = '+' + Number(lb.rival_gap.delta_needed) + ' ' + unit + ' to Pass #' + Number(lb.rival_gap.target_rank || 1);
            } else {
                badge.textContent = 'Top-5 Line: ' + Number(promoCutoff).toLocaleString() + ' ' + unit;
            }
        }

        if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
            window.CNM_GAMIFIED_CHARTS.mountAll();
        }
    }

    var tabBtns = root.querySelectorAll('[data-arena-board]');
    tabBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var board = btn.getAttribute('data-arena-board') || 'weekly_xp';
            tabBtns.forEach(function (b) {
                var active = (b === btn);
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            fetch(restBase + '/leaderboard?board=' + encodeURIComponent(board), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            }).then(function (r) { return r.json(); }).then(function (json) {
                if (json && json.leaderboard) {
                    renderBoardRows(json.leaderboard, board);
                    updateRaceTrack(json.leaderboard, board);
                }
            }).catch(function () {});
        });
    });

    var saveBtn = document.getElementById('cnmArenaSaveIdentityBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            var cs = (document.getElementById('cnmArenaCallsignInput') || {}).value || '';
            var pv = (document.getElementById('cnmArenaPrivacySelect') || {}).value || 'callsign';
            var st = document.getElementById('cnmArenaIdentityStatus');
            fetch(restBase + '/callsign', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({ callsign: cs, privacy_mode: pv })
            }).then(function (r) { return r.json(); }).then(function (json) {
                if (st) {
                    st.textContent = (json && json.success) ? 'Identity updated cleanly.' : 'Could not update identity.';
                }
                window.dispatchEvent(new CustomEvent('cnm:sfx', { detail: { cue: 'xp_tick' } }));
            }).catch(function () {});
        });
    }

    root.addEventListener('click', function (e) {
        var claimBtn = e.target && e.target.closest ? e.target.closest('[data-claim-quest]') : null;
        if (!claimBtn || claimBtn.disabled) return;
        claimBtn.disabled = true;
        fetch(restBase + '/quests/claim', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({
                scope: claimBtn.getAttribute('data-claim-scope') || 'daily',
                quest_key: claimBtn.getAttribute('data-claim-quest') || ''
            })
        }).then(function (r) { return r.json(); }).then(function (json) {
            if (json && json.success) {
                claimBtn.textContent = 'Claimed';
                var xpEl = document.getElementById('cnmArenaTotalXp');
                if (xpEl && json.result && typeof json.result.total_xp === 'number') {
                    xpEl.textContent = Number(json.result.total_xp).toLocaleString();
                }
                window.dispatchEvent(new CustomEvent('cnm:xp-awarded', {
                    detail: { xp_awarded: (json.result && json.result.xp_awarded) || 50, label: 'Quest Claimed!', sfx_cue: 'quest_clear' }
                }));
            } else {
                claimBtn.disabled = false;
            }
        }).catch(function () { claimBtn.disabled = false; });
    });
})();
</script>
