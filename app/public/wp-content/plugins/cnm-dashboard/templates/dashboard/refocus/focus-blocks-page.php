<?php
/**
 * Template: REFOCUS Focus Blocks v1
 *
 * Route: /dashboard/refocus/focus-blocks (aliases: /dashboard#focus-blocks, /dashboard#refocus-focus-blocks)
 * Runtime Stores: wp_cnm_focus_sessions_active, wp_cnm_focus_sessions, canonical power_planner/default
 *
 * Variables injected by RefocusFocusBlocksController:
 * @var array<string, mixed> $focus_envelope
 * @var string               $rest_base_url
 * @var string               $daily_missions_api_url
 * @var string               $rest_nonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 3) . '/cnm-dashboard.php');

$themeCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-theme.css';
$themeCssVer = is_file($themeCssDiskPath) ? (string) filemtime($themeCssDiskPath) : '1.1.0';
$fbCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-focus-blocks.css';
$fbCssVer = is_file($fbCssDiskPath) ? (string) filemtime($fbCssDiskPath) : '1.0.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$fbJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-focus-blocks.js';
$fbJsVer = is_file($fbJsDiskPath) ? (string) filemtime($fbJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$fbCssUrl = add_query_arg('ver', $fbCssVer, plugins_url('assets/css/refocus-focus-blocks.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$fbJsUrl = add_query_arg('ver', $fbJsVer, plugins_url('assets/js/refocus-focus-blocks.js', $pluginMainFile));

$status = (string) ($focus_envelope['status'] ?? 'ok');
$canEdit = !empty($focus_envelope['can_edit']);
$student = is_array($focus_envelope['student'] ?? null) ? $focus_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($focus_envelope['navigation'] ?? null) ? $focus_envelope['navigation'] : [];
$backWorkspace = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : ['label' => 'My workspace', 'url' => site_url('/dashboard#today')];
$overviewNav = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => true];
$navGroups = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')];

$vm = is_array($focus_envelope['focus_view'] ?? null) ? $focus_envelope['focus_view'] : [];
$returnCtx = is_array($vm['return_context'] ?? null) ? $vm['return_context'] : [];
$returnTo = (string) ($returnCtx['return_to'] ?? 'daily_missions');
$dailyMissionsUrl = (string) ($returnCtx['daily_missions_url'] ?? ($isParentView ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions')) : site_url('/dashboard/refocus/daily-missions')));
$weeklyPlannerUrl = (string) ($returnCtx['weekly_planner_url'] ?? ($isParentView ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner')) : site_url('/dashboard/refocus/weekly-planner')));

$ready = is_array($vm['ready'] ?? null) ? $vm['ready'] : [];
$selectedMission = is_array($ready['selected_mission'] ?? null) ? $ready['selected_mission'] : null;
$rawPreset = isset($_GET['preset']) ? (int) $_GET['preset'] : (isset($_GET['suggested_duration']) ? (int) $_GET['suggested_duration'] : 0);
if ($rawPreset >= 15 && $rawPreset <= 180) {
    $suggestedMins = $rawPreset;
    $suggestionLabel = $rawPreset . ' min preset selected · Ready to focus.';
    if (!isset($vm['ready']) || !is_array($vm['ready'])) {
        $vm['ready'] = [];
    }
    $vm['ready']['suggested_duration_minutes'] = $suggestedMins;
    $vm['ready']['duration_suggestion_label'] = $suggestionLabel;
    $vm['ready']['requested_preset_minutes'] = $suggestedMins;
} else {
    $suggestedMins = (int) ($ready['suggested_duration_minutes'] ?? 90);
    $suggestionLabel = (string) ($ready['duration_suggestion_label'] ?? '90 min default · Adjust anytime.');
}
$summary = is_array($vm['summary'] ?? null) ? $vm['summary'] : [];
$recToday = is_array($summary['recorded_today'] ?? null) ? $summary['recorded_today'] : [];
$sevenAvg = is_array($summary['seven_day_average'] ?? null) ? $summary['seven_day_average'] : [];

$renderNavIcon = static function (string $key): string {
    return match ($key) {
        'overview' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>',
        'rank_snapshot' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V10"/><path d="M12 20V4"/><path d="M18 20v-6"/></svg>',
        'blueprint' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
        'weekly_planner' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'daily_missions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>',
        'focus_blocks' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5"/><path d="M9 2h6"/></svg>',
        'mock_autopsy' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15h6"/></svg>',
        'weekly_review' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
        'strategy_lessons' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'strategy_sessions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'progress_wins' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
        default => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Focus Blocks — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-focus-blocks.css', 'cnm-refocus-focus-blocks'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmFbMainContent">Skip to Focus Blocks</a>

<div class="cnm-rh-shell"
     id="cnmFbShell"
     data-focus-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-daily-missions-api-url="<?php echo esc_url($daily_missions_api_url ?? ''); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-login-url="<?php echo esc_url(wp_login_url(site_url('/dashboard/refocus/focus-blocks'))); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'focus_blocks';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">
        <header class="cnm-rh-mobile-topbar">
            <button type="button"
                    class="cnm-rh-menu-btn"
                    id="cnmRhMenuBtn"
                    aria-expanded="false"
                    aria-controls="cnmRhNavDrawer"
                    aria-label="Open REFOCUS program menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                    <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                </svg>
                <span>Menu</span>
            </button>

            <a class="cnm-rh-mobile-brand" href="<?php echo esc_url($isParentView ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus')) : site_url('/dashboard/refocus')); ?>">
                <span class="cnm-rh-mobile-brand-mark">CNM</span>
                <span class="cnm-rh-mobile-brand-sub">REFOCUS</span>
            </a>

            <a class="cnm-rh-mobile-avatar-link"
               href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
               aria-label="<?php echo esc_attr($studentName . ' — Return to workspace'); ?>">
                <?php echo esc_html($studentInitials); ?>
            </a>
        </header>

        <main class="cnm-fb-main" id="cnmFbMainContent">
<?php if (empty($isParentView) && (!empty($is_trial_expired_readonly) || !empty($snapshot['is_trial_expired_readonly']) || !empty($missions_envelope['is_trial_expired_readonly']) || !empty($missions['is_trial_expired_readonly']) || !empty($focus_envelope['is_trial_expired_readonly']) || !empty($focus['is_trial_expired_readonly']) || !empty($pw_envelope['is_trial_expired_readonly']) || !empty($progress['is_trial_expired_readonly']) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-fb-state-card cnm-fb-restricted-card" role="alert">
                    <span class="cnm-fb-kicker">REFOCUS · Access Required</span>
                    <h1>Focus Blocks</h1>
                    <p><?php echo esc_html((string) ($focus_envelope['error_message'] ?? 'Active REFOCUS entitlement is required.')); ?></p>
                    <a class="cnm-fb-btn cnm-fb-btn-primary" href="<?php echo esc_url(site_url('/dashboard#programs')); ?>">View Programs</a>
                </section>
            <?php elseif ($status === 'unavailable' || empty($vm)): ?>
                <section class="cnm-fb-state-card cnm-fb-unavailable-card" id="cnmFbUnavailableCard" role="alert">
                    <span class="cnm-fb-kicker">REFOCUS · Service Unavailable</span>
                    <h1>Focus Blocks is temporarily unavailable</h1>
                    <p><?php echo esc_html((string) ($focus_envelope['error_message'] ?? 'Could not load Focus Blocks right now. Your recorded sessions and Daily Missions are untouched.')); ?></p>
                    <div class="cnm-fb-action-row">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbReloadUnavailableBtn" onclick="window.location.reload();">Retry loading</button>
                        <a class="cnm-fb-btn cnm-fb-btn-secondary" href="<?php echo esc_url($dailyMissionsUrl); ?>">&larr; Back to Daily Missions</a>
                    </div>
                </section>
            <?php else: ?>
                <!-- Top Page Header -->
                <header class="cnm-fb-header">
                    <div class="cnm-fb-header-left">
                        <div class="cnm-fb-breadcrumb-row">
                            <span class="cnm-fb-kicker">REFOCUS / Focus Blocks</span>
                            <a class="cnm-fb-return-link"
                               id="cnm-focus-back-daily-missions-link"
                               href="<?php echo esc_url($dailyMissionsUrl); ?>">&larr; Daily Missions</a>
                            <?php if ($returnTo === 'weekly_planner'): ?>
                                <a class="cnm-fb-return-link"
                                   id="cnm-focus-back-weekly-planner-link"
                                   href="<?php echo esc_url($weeklyPlannerUrl); ?>">&larr; Weekly Planner</a>
                            <?php endif; ?>
                        </div>
                        <h1 class="cnm-fb-page-title" data-cnm-lex="refocus.nav.focus_blocks"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('refocus.nav.focus_blocks', (int) $studentId, 'Study Timer') : 'Focus Blocks'); ?></h1>
                        <p class="cnm-fb-page-subtitle">Choose one task. Protect time for it. <span class="cnm-xp-badge-pill cnm-gamified-only">+100 XP · +25 XP Perfect Shield</span></p>
                        <?php if ($isParentView): ?>
                            <div class="cnm-fb-parent-pill" id="cnmFbParentReadOnlyBadge">Read-only parent view · Private notes &amp; reflections hidden</div>
                        <?php endif; ?>
                    </div>
                    <div class="cnm-fb-header-right">
                        <div class="cnm-fb-conn-pill" id="cnmFbConnStatusBadge" data-state="saved" aria-live="polite">
                            <span class="cnm-fb-conn-dot" aria-hidden="true"></span>
                            <span id="cnmFbConnStatusText">Saved to workspace</span>
                        </div>
                    </div>
                </header>

                <!-- Ambient Deep-Work Soundscape Synthesizer & Zen Mode Control -->
                <section class="cnm-zen-audio-bar" id="cnmFbSoundscapeBar" aria-label="Ambient focus soundscape and zen mode">
                    <div class="cnm-zen-audio-bar__left">
                        <span class="cnm-zen-audio-label">&#127911; Ambient Audio</span>
                        <div class="cnm-zen-audio-pills" role="group" aria-label="Soundscape preset">
                            <button type="button" class="cnm-zen-audio-pill is-active" data-zen-audio="off" aria-pressed="true">Off</button>
                            <button type="button" class="cnm-zen-audio-pill" data-zen-audio="brown" aria-pressed="false">Warm Brown Noise</button>
                            <button type="button" class="cnm-zen-audio-pill" data-zen-audio="rain" aria-pressed="false">Soft Rain</button>
                            <button type="button" class="cnm-zen-audio-pill" data-zen-audio="40hz" aria-pressed="false">40Hz Deep Focus Hum</button>
                        </div>
                    </div>
                    <div class="cnm-zen-audio-bar__right">
                        <div class="cnm-zen-vol-wrap">
                            <label class="cnm-zen-vol-label" for="cnmZenAudioVolume">Vol</label>
                            <input type="range" id="cnmZenAudioVolume" class="cnm-zen-vol-slider" min="5" max="100" value="35" aria-label="Ambient audio volume">
                            <span class="cnm-zen-vol-pct" id="cnmZenAudioVolPct">35%</span>
                        </div>
                        <span class="cnm-zen-audio-status" id="cnmZenAudioStatus" data-active="false">Audio off</span>
                        <button type="button" class="cnm-zen-toggle-btn" id="cnmZenToggleBtn" aria-pressed="false">
                            &#127756; Zen Fullscreen Mode
                        </button>
                    </div>
                </section>

                <?php if (!$isParentView):
                    $fbTodayMins = max(0, (int) ($recToday['minutes'] ?? (isset($recToday['seconds']) ? round(((int) $recToday['seconds']) / 60) : 0)));
                    $fbDailyGoalMins = 120;
                    $fbDailyFocusBars = [];
                    if ($studentId > 0 && class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
                        try {
                            $fbXpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine();
                            if (method_exists($fbXpEngine, 'getVisualTelemetry')) {
                                $fbTel = $fbXpEngine->getVisualTelemetry($studentId);
                                if (is_array($fbTel) && !empty($fbTel['daily_focus_7d']) && is_array($fbTel['daily_focus_7d'])) {
                                    foreach ($fbTel['daily_focus_7d'] as $dRow) {
                                        if (!is_array($dRow)) {
                                            continue;
                                        }
                                        $fbDailyFocusBars[] = [
                                            'label' => (string) ($dRow['label'] ?? ''),
                                            'value' => max(0, (int) ($dRow['value'] ?? 0)),
                                        ];
                                    }
                                }
                            }
                        } catch (\Throwable $e) {
                            $fbDailyFocusBars = [];
                        }
                    }
                    if (empty($fbDailyFocusBars)) {
                        $fbNowTs = function_exists('current_time') ? (int) current_time('timestamp') : time();
                        for ($fbDayOffset = 6; $fbDayOffset >= 0; $fbDayOffset--) {
                            $fbDayTs = $fbNowTs - ($fbDayOffset * 86400);
                            $fbDailyFocusBars[] = [
                                'label' => date('D', $fbDayTs),
                                'value' => ($fbDayOffset === 0) ? $fbTodayMins : 0,
                            ];
                        }
                    }
                    $fbSevenDayTotalMins = 0;
                    foreach ($fbDailyFocusBars as $fbBarItem) {
                        $fbSevenDayTotalMins += max(0, (int) ($fbBarItem['value'] ?? 0));
                    }
                    $fbFocusBarsPayload = [
                        'bars'   => $fbDailyFocusBars,
                        'target' => $fbDailyGoalMins,
                        'unit'   => 'm',
                        'accent' => 'cyan',
                    ];
                    $fbFocusBarsJson = wp_json_encode($fbFocusBarsPayload);
                    if (!is_string($fbFocusBarsJson) || $fbFocusBarsJson === '') {
                        $fbFocusBarsJson = '{"bars":[],"target":120,"unit":"m","accent":"cyan"}';
                    }
                    $fbReactorChargePayload = [
                        'value'    => min($fbDailyGoalMins, $fbTodayMins),
                        'max'      => $fbDailyGoalMins,
                        'segments' => 12,
                        'label'    => "Today's Deep-Work Reactor",
                        'unit'     => 'min',
                        'accent'   => $fbTodayMins >= $fbDailyGoalMins ? 'emerald' : 'gold',
                    ];
                    $fbReactorChargeJson = wp_json_encode($fbReactorChargePayload);
                    if (!is_string($fbReactorChargeJson) || $fbReactorChargeJson === '') {
                        $fbReactorChargeJson = '{"value":0,"max":120,"segments":12,"label":"Today\u0027s Deep-Work Reactor","unit":"min","accent":"gold"}';
                    }
                    $fbReactorPct = min(100, (int) round(($fbTodayMins / $fbDailyGoalMins) * 100));
                ?>
                    <!-- Focus Reactor Gamified Visual Deck (Strictly Gamified Mode Only) -->
                    <section id="cnmFocusReactorCharts" class="cnm-gchart-grid cnm-gamified-only" aria-label="Focus Reactor Visual Telemetry" style="margin: 0 0 18px;">
                        <div class="cnm-gchart-card">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">7-DAY FOCUS OUTPUT</span>
                                <span class="cnm-gchart-badge"><?php echo esc_html($fbSevenDayTotalMins . ' min / 7d'); ?></span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="vertical-bars"
                                 data-cnm-chart-data="<?php echo esc_attr($fbFocusBarsJson); ?>">
                            </div>
                        </div>
                        <div class="cnm-gchart-card">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">TODAY&rsquo;S REACTOR CHARGE</span>
                                <span class="cnm-gchart-badge"><?php echo esc_html($fbTodayMins . ' / ' . $fbDailyGoalMins . ' min (' . $fbReactorPct . '%)'); ?></span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="segmented-xp-bar"
                                 data-cnm-chart-data="<?php echo esc_attr($fbReactorChargeJson); ?>">
                            </div>
                            <p class="cnm-gchart-sub" style="margin: 8px 0 0; font-size: 12px; opacity: 0.82;">
                                <?php echo esc_html($fbTodayMins >= $fbDailyGoalMins ? 'Daily 120 min deep-work target reached · Pauses excluded.' : ('Target: ' . $fbDailyGoalMins . ' min confirmed deep work today · Pauses excluded.')); ?>
                            </p>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Deep Focus Lock-In Banner (Visible while a focus session is running) -->
                <div class="cnm-focus-lockin-banner" id="cnmFocusLockInBanner" role="status" aria-live="polite" hidden>
                    <span>Deep Focus Active &middot; Stay in the Arena</span>
                    <span style="font-size: 12.5px; color: #CBD5E1; font-weight: 600;">One uninterrupted block protects your clarity.</span>
                </div>

                <!-- Distinct Recovery, Two-Tab, Uncertain-Interval & Conflict Banners -->
                <div id="focusActiveRecoveryBanner" class="cnm-fb-banner cnm-fb-banner-recovery" hidden role="status" aria-live="polite">
                    <div class="cnm-fb-banner-head">
                        <strong id="cnmFbRecoveryBannerTitle">Local save succeeded · Brief connection loss</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-warn" id="cnmFbRecoveryBannerPill">Pending sync</span>
                    </div>
                    <p id="cnmFbRecoveryBannerBody">Saved on this device · Awaiting server sync. Mission completion is not automatic.</p>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbRetrySyncBtn">Retry sync</button>
                        <a class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbReauthLink" href="<?php echo esc_url(wp_login_url(site_url('/dashboard/refocus/focus-blocks'))); ?>" hidden>Sign in again</a>
                    </div>
                </div>

                <div id="cnmFbOutcomeRecoveryBanner" class="cnm-fb-banner cnm-fb-banner-recovery" hidden role="status" aria-live="polite">
                    <div class="cnm-fb-banner-head">
                        <strong id="cnmFbOutcomeRecoveryTitle">Pending mission outcome draft</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-warn" id="cnmFbOutcomeRecoveryPill">Outcome pending</span>
                    </div>
                    <p id="cnmFbOutcomeRecoveryBody">Your Focus Block study time was saved, and a mission outcome draft is saved on this device.</p>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbResumeOutcomeDraftBtn">Resume outcome draft</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbDiscardOutcomeDraftBtn">Discard draft</button>
                    </div>
                </div>

                <div id="cnmFbLocalStorageFailBanner" class="cnm-fb-banner cnm-fb-banner-danger" hidden role="alert">
                    <div class="cnm-fb-banner-head">
                        <strong>Couldn&rsquo;t save on this device</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-danger">Not synced to your account</span>
                    </div>
                    <p id="cnmFbLocalStorageFailBody">Recent changes are only held in this open tab. Reloading or closing it may lose them.</p>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbRetrySaveAfterLocalFailBtn">Retry save</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCopySummaryBtn">Copy session summary</button>
                    </div>
                </div>

                <div id="cnmFbTwoTabBanner" class="cnm-fb-banner cnm-fb-banner-warn" hidden role="alert">
                    <div class="cnm-fb-banner-head">
                        <strong>Active in another tab</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-warn">View-only in this tab</span>
                    </div>
                    <p id="cnmFbTwoTabBody">Another browser tab currently controls this Focus Block. Take control here to pause, log distractions, or finish.</p>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbTakeControlBtn">Take control in this tab</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbRefreshTabStateBtn">Refresh state</button>
                    </div>
                </div>

                <div id="cnmFbUncertainBanner" class="cnm-fb-banner cnm-fb-banner-warn" hidden role="alert">
                    <div class="cnm-fb-banner-head">
                        <strong>Review an uncertain interval</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-warn">Timing uncertain</span>
                    </div>
                    <p id="cnmFbUncertainReason">Device sleep interrupted reliable timing. No uncertain time is added automatically.</p>
                    <div class="cnm-fb-uncertain-metrics">
                        <div class="cnm-fb-uncertain-metric">
                            <span class="cnm-fb-metric-val" id="cnmFbUncertainConfirmedVal">0 min</span>
                            <span class="cnm-fb-metric-lbl">confirmed</span>
                        </div>
                        <div class="cnm-fb-uncertain-metric">
                            <span class="cnm-fb-metric-val" id="cnmFbUncertainGapVal">0 min</span>
                            <span class="cnm-fb-metric-lbl">uncertain</span>
                        </div>
                    </div>
                    <div class="cnm-fb-uncertain-adjust-box" id="cnmFbUncertainAdjustBox" hidden>
                        <label for="cnmFbUncertainManualMins">Minutes you were actively studying during this gap (labelled self-reported):</label>
                        <div class="cnm-fb-inline-row">
                            <input type="number" id="cnmFbUncertainManualMins" class="cnm-fb-input" min="0" max="180" value="0">
                            <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbConfirmManualUncertainBtn">Save self-reported note</button>
                        </div>
                    </div>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbExcludeUncertainBtn">Exclude interval</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbShowUncertainManualBtn">Review / add manual time</button>
                    </div>
                </div>

                <div id="cnmFbModifiedDraftBanner" class="cnm-fb-banner cnm-fb-banner-warn" hidden role="alert">
                    <div class="cnm-fb-banner-head">
                        <strong>Session already saved before connection drop</strong>
                        <span class="cnm-fb-badge cnm-fb-badge-warn">Reflection changed</span>
                    </div>
                    <p id="cnmFbModifiedDraftBody">Your Focus Block study time and rewards were already saved once. Confirm below to update your saved reflection without duplicating minutes or XP.</p>
                    <div class="cnm-fb-banner-actions">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbReconcileReflectionBtn">Update saved reflection</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbKeepCommittedReflectionBtn">Keep earlier saved version</button>
                    </div>
                </div>

                <div id="cnmFbToastBanner" class="cnm-fb-toast" hidden role="status" aria-live="polite"></div>

                <!-- Two-Column Workspace Grid -->
                <div class="cnm-fb-grid" id="cnmFbWorkspaceGrid">
                    <!-- Primary Focus Column -->
                    <div class="cnm-fb-primary-col">

                        <!-- 1. READY SCREEN -->
                        <section class="cnm-fb-card" id="cnmFbReadySection" aria-labelledby="cnmFbReadyHeading">
                            <div class="cnm-fb-card-top">
                                <h2 class="cnm-fb-section-title" id="cnmFbReadyHeading"><span id="focusSessionStateTitle">Ready to focus.</span></h2>
                                <div class="cnm-fb-pill-group">
                                    <span class="cnm-fb-subject-pill" id="cnmFbReadySubjectPill" data-subject="Physics">Physics</span>
                                    <span class="cnm-fb-source-pill" id="focusMissionSourceBadge">From Daily Missions</span>
                                </div>
                            </div>

                            <div id="cnmFbMissingMissionAlert" class="cnm-fb-inline-notice" hidden role="status"></div>

                            <!-- Selected Mission Box -->
                            <div class="cnm-fb-mission-box" id="focusCanonicalMissionBox">
                                <div id="focusLinkedMissionCard" data-canonical-task-id="<?php echo esc_attr((string) ($selectedMission['id'] ?? '')); ?>">
                                    <div class="cnm-fb-mission-header-row">
                                        <span class="cnm-fb-field-kicker" id="cnmFbMissionModeKicker">Mission</span>
                                        <?php if ($canEdit): ?>
                                            <button type="button" class="cnm-fb-link-btn" id="cnmFbOpenPickerBtn">Change mission &rarr;</button>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="cnm-fb-mission-title" id="focusCanonicalMissionTitle"><?php echo esc_html((string) ($selectedMission['title'] ?? 'Choose a mission or standalone study objective')); ?></h3>
                                    <div class="cnm-fb-mission-meta" id="cnmFbReadyMissionMeta"></div>
                                    <div class="cnm-fb-criterion-box" id="cnmFbReadyCriterionBox" hidden>
                                        <span class="cnm-fb-criterion-lbl">Done means:</span>
                                        <span id="cnmFbReadyCriterionText"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Empty-missions helper when student has no Daily Missions -->
                            <div class="cnm-fb-empty-missions-box" id="cnmFbNoMissionsBox" hidden>
                                <p>No Daily Missions are scheduled yet. Start a standalone Focus Block below or open Daily Missions to plan today&rsquo;s tasks.</p>
                                <div class="cnm-fb-inline-row">
                                    <a class="cnm-fb-btn cnm-fb-btn-secondary" href="<?php echo esc_url($dailyMissionsUrl); ?>">Open Daily Missions</a>
                                </div>
                            </div>

                            <!-- Standalone Mode Extra Subject / Chapter Inputs -->
                            <div class="cnm-fb-standalone-fields" id="cnmFbStandaloneFields" hidden>
                                <div class="cnm-fb-form-row">
                                    <div class="cnm-fb-field">
                                        <label for="cnmFbStandaloneSubject">Subject</label>
                                        <select id="cnmFbStandaloneSubject" class="cnm-fb-select">
                                            <option value="Physics">Physics</option>
                                            <option value="Chemistry">Chemistry</option>
                                            <option value="Mathematics">Mathematics</option>
                                            <option value="Biology">Biology</option>
                                            <option value="General">General</option>
                                        </select>
                                    </div>
                                    <div class="cnm-fb-field">
                                        <label for="cnmFbStandaloneChapter">Chapter / topic (optional)</label>
                                        <input type="text" id="cnmFbStandaloneChapter" list="cnmFbCanonicalChaptersList" class="cnm-fb-input" maxlength="160" placeholder="e.g. Rotational Dynamics">
                                        <datalist id="cnmFbCanonicalChaptersList">
                                            <?php
                                            $fbCatalog = \CNM\Dashboard\Services\ChapterWeightageData::getEnrichedCatalogForExam('ALL');
                                            foreach ($fbCatalog as $fbSubj => $fbClasses):
                                                foreach ($fbClasses as $fbCls => $fbChaps):
                                                    foreach ($fbChaps as $fbCh):
                                                        $fbLabel = sprintf('%s · %s (%s%s)', $fbSubj, $fbCls, (string) $fbCh['weightage_label'], !empty($fbCh['yield_short']) ? ' · ' . $fbCh['yield_short'] : '');
                                            ?>
                                                <option value="<?php echo esc_attr((string) $fbCh['clean_title']); ?>" label="<?php echo esc_attr($fbLabel); ?>"></option>
                                            <?php
                                                    endforeach;
                                                endforeach;
                                            endforeach;
                                            ?>
                                        </datalist>
                                    </div>
                                </div>
                                <p class="cnm-fb-hint">Standalone Focus Blocks record study time without creating a planner task.</p>
                            </div>

                            <!-- Session Objective -->
                            <div class="cnm-fb-field">
                                <label for="cnmFbReadyObjectiveInput">Your objective</label>
                                <input type="text"
                                       id="cnmFbReadyObjectiveInput"
                                       class="cnm-fb-input"
                                       maxlength="250"
                                       placeholder="What concretely do you intend to study in this block?"
                                       value="<?php echo esc_attr((string) ($selectedMission['objective'] ?? '')); ?>"
                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                <div id="focusCanonicalMissionObjective" class="cnm-fb-sr-mirror"><?php echo esc_html((string) ($selectedMission['objective'] ?? '')); ?></div>
                            </div>

                            <!-- Customisable Focus Duration -->
                            <div class="cnm-fb-field">
                                <span class="cnm-fb-label" id="cnmFbDurationGroupLabel">Focus duration</span>
                                <div class="cnm-fb-duration-grid" role="group" aria-labelledby="cnmFbDurationGroupLabel">
                                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 25 ? ' active' : ''; ?>" id="btnDuration25" data-duration-preset="25">25 min</button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo in_array($suggestedMins, [45, 50], true) ? ' active' : ''; ?>" id="btnDuration45" data-duration-preset="<?php echo $suggestedMins === 50 ? '50' : '45'; ?>"><?php echo $suggestedMins === 50 ? '50 min' : '45 min'; ?></button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 60 ? ' active' : ''; ?>" id="btnDuration60" data-duration-preset="60">60 min</button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo (!in_array($suggestedMins, [25, 45, 50, 60], true) && $suggestedMins === 90) ? ' active' : ''; ?>" id="btnDuration90" data-duration-preset="90">90 min</button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo (!in_array($suggestedMins, [25, 45, 50, 60, 90], true)) ? ' active' : ''; ?>" id="btnDurationCustom" data-duration-preset="custom">Custom</button>
                                </div>
                                <div class="cnm-fb-custom-dur-wrap" id="cnmFbCustomDurationWrap" hidden>
                                    <label for="cnmFbCustomDurationInput">Custom duration (minutes, 5–300)</label>
                                    <input type="number" id="cnmFbCustomDurationInput" class="cnm-fb-input" min="1" max="300" value="<?php echo esc_attr((string) $suggestedMins); ?>">
                                </div>
                                <p class="cnm-fb-hint" id="cnmFbDurationHint"><?php echo esc_html($suggestionLabel); ?></p>
                            </div>

                            <details class="cnm-fb-prep-details">
                                <summary>Prepare your space</summary>
                                <ul class="cnm-fb-prep-list">
                                    <li>Keep your textbook, notebook, or linked lesson ready before starting.</li>
                                    <li>Put your phone out of reach; if something pulls your attention, log it quickly without guilt.</li>
                                    <li>Opening your linked lesson preserves your running Focus Block.</li>
                                </ul>
                            </details>

                            <?php if ($canEdit): ?>
                                <div class="cnm-fb-cta-row">
                                    <button type="button" class="cnm-fb-btn cnm-fb-btn-primary cnm-fb-btn-lg" id="cnmFbStartBtn">
                                        Start Focus Block &rarr;
                                    </button>
                                    <a class="cnm-fb-btn cnm-fb-btn-secondary" id="focusCanonicalMissionActivity" href="#" hidden>
                                        Open lesson
                                    </a>
                                    <button type="button" class="cnm-fb-link-btn" id="cnmFbToggleStandaloneBtn">
                                        Study something else
                                    </button>
                                </div>
                            <?php endif; ?>
                        </section>

                        <!-- 2. ACTIVE & PAUSED SESSION SCREEN (Zero decorative timer ring) -->
                        <section class="cnm-fb-card" id="cnmFbActiveSection" hidden aria-labelledby="cnmFbActiveTitle">
                            <div class="cnm-fb-card-top">
                                <div class="cnm-fb-pill-group">
                                    <span class="cnm-fb-subject-pill" id="cnmFbActiveSubjectPill">Physics</span>
                                    <span class="cnm-fb-source-pill" id="cnmFbActiveSourcePill">From Daily Missions</span>
                                </div>
                                <span class="cnm-fb-status-pill" id="cnmFbActiveStateBadge" data-state="active">In progress</span>
                            </div>

                            <h2 class="cnm-fb-active-title" id="cnmFbActiveTitle">Focus Block</h2>
                            <div class="cnm-fb-mission-meta" id="cnmFbActiveChapterMeta"></div>

                            <div class="cnm-fb-active-obj-box">
                                <div class="cnm-fb-mission-header-row">
                                    <span class="cnm-fb-field-kicker">Your objective</span>
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="cnm-fb-link-btn" id="cnmFbEditActiveObjBtn">Edit objective</button>
                                    <?php endif; ?>
                                </div>
                                <p class="cnm-fb-active-obj-text" id="cnmFbActiveObjectiveText"></p>
                                <div class="cnm-fb-inline-edit-obj" id="cnmFbActiveObjEditWrap" hidden>
                                    <label class="cnm-fb-sr-only" for="cnmFbActiveObjInput">Edit session objective</label>
                                    <input type="text" id="cnmFbActiveObjInput" class="cnm-fb-input" maxlength="250">
                                    <div class="cnm-fb-inline-row">
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSaveActiveObjBtn">Save objective</button>
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelActiveObjBtn">Cancel</button>
                                    </div>
                                </div>
                            </div>

                            <div id="cnmFbMidSessionChangeNotice" class="cnm-fb-inline-notice" hidden role="status"></div>

                            <!-- Typographic Timer Readout & Zen Mode Breathing Radial Progress Ring -->
                            <div class="cnm-fb-timer-box" id="cnmFbTimerBox">
                                <div class="cnm-zen-momentum-row">
                                    <span class="cnm-zen-momentum-badge" id="cnmZenMomentumBadge" data-state="active">
                                        <span class="cnm-zen-momentum-dot" aria-hidden="true"></span>
                                        <span id="cnmZenMomentumText">Deep Focus Momentum &middot; Locked In</span>
                                    </span>
                                </div>
                                <div class="cnm-zen-ring-stage" id="cnmZenRingStage" aria-hidden="true">
                                    <div class="cnm-zen-ring-halo"></div>
                                    <svg class="cnm-zen-ring-svg" viewBox="0 0 200 200">
                                        <defs>
                                            <linearGradient id="cnmZenRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                                <stop offset="0%" stop-color="#38BDF8" />
                                                <stop offset="55%" stop-color="#D4AF37" />
                                                <stop offset="100%" stop-color="#FDE68A" />
                                            </linearGradient>
                                        </defs>
                                        <circle class="cnm-zen-ring-track" cx="100" cy="100" r="86" />
                                        <circle class="cnm-zen-ring-progress" id="cnmZenProgressCircle" cx="100" cy="100" r="86"
                                                stroke-dasharray="540.35" stroke-dashoffset="0" />
                                    </svg>
                                    <div class="cnm-zen-ring-center-label">
                                        <span class="cnm-zen-ring-pct" id="cnmZenRingPct">100%</span>
                                        <span class="cnm-zen-ring-sub">Deep Work</span>
                                    </div>
                                </div>
                                <div class="cnm-fb-timer-main-line">
                                    <span class="cnm-fb-clock-digits" id="cnmFbRemainingClock">60:00</span>
                                    <span class="cnm-fb-clock-planned" id="cnmFbPlannedLabel">remaining of 60 min</span>
                                </div>
                                <div class="cnm-fb-clock-elapsed" id="cnmFbElapsedLabel">0m 00s elapsed &middot; Pauses excluded</div>
                                <div class="cnm-fb-clock-submeta" id="cnmFbActiveSubMeta"></div>
                            </div>

                            <?php if ($canEdit): ?>
                                <div class="cnm-fb-active-controls" id="cnmFbActiveControls">
                                    <div class="cnm-fb-control-pair">
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbPauseBtn">&#10074;&#10074; Pause</button>
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbResumeBtn" hidden>&#9654; Resume</button>
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbOpenDistractionBtn">&#9873; Log distraction</button>
                                    </div>
                                    <button type="button" class="cnm-fb-btn cnm-fb-btn-outline-wide" id="cnmFbFinishBtn">Finish block</button>
                                    <p class="cnm-fb-hint" id="cnmFbActiveFooterHint">Record your outcome when you finish. Ending early preserves recorded study time and leaves the mission unfinished.</p>
                                </div>
                            <?php endif; ?>

                            <!-- Supporting Linked Learning Activity -->
                            <div class="cnm-fb-linked-activity-card" id="cnmFbActiveActivityCard" hidden>
                                <div>
                                    <span class="cnm-fb-field-kicker" id="cnmFbActiveActivityKind">Linked learning activity</span>
                                    <div class="cnm-fb-activity-title" id="cnmFbActiveActivityTitle"></div>
                                </div>
                                <a class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbActiveActivityLink" href="#">Open lesson &rarr;</a>
                            </div>
                        </section>

                        <!-- 3. FINISH & RECORD SESSION OUTCOME SCREEN (Timer ended / Finished early) -->
                        <section class="cnm-fb-card" id="cnmFbFinishSection" hidden aria-labelledby="cnmFbFinishHeading">
                            <div class="cnm-fb-card-top">
                                <span class="cnm-fb-status-pill" id="cnmFbFinishStateBadge" data-state="timer_ended">Planned time ended</span>
                                <span class="cnm-fb-subject-pill" id="cnmFbFinishSubjectPill">Physics</span>
                            </div>

                            <h2 class="cnm-fb-section-title" id="cnmFbFinishHeading">Review &amp; save your Focus Block</h2>
                            <p class="cnm-fb-hint" id="cnmFbFinishSubcopy">Your mission stays unfinished until you record a mission outcome.</p>

                            <div class="cnm-fb-finish-metrics">
                                <div class="cnm-fb-stat-tile">
                                    <span class="cnm-fb-stat-lbl">Planned duration</span>
                                    <strong class="cnm-fb-stat-val" id="cnmFbFinishPlannedVal">60 min</strong>
                                </div>
                                <div class="cnm-fb-stat-tile">
                                    <span class="cnm-fb-stat-lbl">Recorded study time</span>
                                    <strong class="cnm-fb-stat-val" id="cnmFbFinishRecordedVal">60 min</strong>
                                    <span class="cnm-fb-stat-note" id="cnmFbFinishRecordedNote">Pauses excluded</span>
                                </div>
                                <div class="cnm-fb-stat-tile">
                                    <span class="cnm-fb-stat-lbl">Distractions logged</span>
                                    <strong class="cnm-fb-stat-val" id="cnmFbFinishDistractionVal">0</strong>
                                    <span class="cnm-fb-stat-note" id="cnmFbFinishDistractionNote">No penalty for honest logging</span>
                                </div>
                            </div>

                            <div id="cnmFbFinishReportedAdjNotice" class="cnm-fb-inline-notice" hidden></div>

                            <div class="cnm-fb-field">
                                <label for="cnmFbReflectionInput">Optional reflection (private to your workspace)</label>
                                <textarea id="cnmFbReflectionInput" class="cnm-fb-textarea" rows="3" maxlength="2000" placeholder="What clicked, what slowed you down, or where should you pick up next?"></textarea>
                            </div>

                            <?php if ($canEdit): ?>
                                <div class="cnm-fb-cta-row">
                                    <button type="button" class="cnm-fb-btn cnm-fb-btn-primary cnm-fb-btn-lg" id="cnmFbSaveSessionBtn">Save session</button>
                                </div>

                                <div class="cnm-fb-extend-box" id="cnmFbExtendBox">
                                    <span class="cnm-fb-field-kicker">Continue studying</span>
                                    <div class="cnm-fb-inline-row">
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" data-fb-extend="15">+15 min</button>
                                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" data-fb-extend="30">+30 min</button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </section>

                        <!-- 4. SAVED SESSION RECEIPT & MISSION FOLLOW-UP -->
                        <section class="cnm-fb-card" id="cnmFbSavedSection" hidden aria-labelledby="cnmFbSavedHeading">
                            <div class="cnm-fb-card-top">
                                <span class="cnm-fb-status-pill" data-state="saved">Saved session</span>
                                <span class="cnm-fb-subject-pill" id="cnmFbSavedSubjectPill">Physics</span>
                            </div>

                            <h2 class="cnm-fb-section-title" id="cnmFbSavedHeading">Focus Block saved to your workspace</h2>
                            <p class="cnm-fb-hint" id="cnmFbSavedSummaryText"></p>

                            <div id="cnmFbSavedObjChangedBox" class="cnm-fb-banner cnm-fb-banner-warn" hidden>
                                <strong>Mission objective changed during this session</strong>
                                <p id="cnmFbSavedObjChangedBody"></p>
                                <label class="cnm-fb-check-row" for="cnmFbObjChangeAckCheck">
                                    <input type="checkbox" id="cnmFbObjChangeAckCheck">
                                    <span>I reviewed the updated mission objective before recording an outcome for the current mission.</span>
                                </label>
                            </div>

                            <div id="cnmFbSavedMissingMissionBox" class="cnm-fb-inline-notice" hidden></div>

                            <div class="cnm-fb-cta-row">
                                <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbOpenMissionOutcomeBtn">Record mission outcome</button>
                                <a class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbBackToMissionsBtn" href="<?php echo esc_url($dailyMissionsUrl); ?>">Back to Daily Missions</a>
                                <button type="button" class="cnm-fb-link-btn" id="cnmFbStartAnotherBtn">Start another Focus Block</button>
                            </div>
                        </section>
                    </div>

                    <!-- Right Summary & Recent Sessions Column -->
                    <aside class="cnm-fb-side-col" aria-label="Recorded study summary and recent Focus Blocks">
                        <section class="cnm-fb-card cnm-fb-summary-card">
                            <div class="cnm-fb-summary-block">
                                <span class="cnm-fb-field-kicker">Recorded today</span>
                                <strong class="cnm-fb-big-stat" id="cnmFbRecordedTodayVal"><?php echo esc_html((string) ($recToday['formatted'] ?? '0 min')); ?></strong>
                                <span class="cnm-fb-hint"><?php echo esc_html((string) ($recToday['detail_label'] ?? 'Timer-recorded time · Pauses excluded')); ?></span>
                            </div>

                            <div class="cnm-fb-summary-divider"></div>

                            <div class="cnm-fb-summary-block">
                                <span class="cnm-fb-field-kicker" id="cnmFbSevenDayPeriodLabel"><?php echo esc_html((string) ($sevenAvg['period_label'] ?? '7-day average (timer-recorded)')); ?></span>
                                <strong class="cnm-fb-mid-stat" id="cnmFbSevenDayAvgVal"><?php echo esc_html((string) ($sevenAvg['formatted'] ?? '0 min / day')); ?></strong>
                            </div>
                        </section>

                        <section class="cnm-fb-card cnm-fb-history-card" aria-labelledby="cnmFbHistoryHeading">
                            <div class="cnm-fb-mission-header-row">
                                <h2 class="cnm-fb-side-heading" id="cnmFbHistoryHeading">Recent sessions</h2>
                            </div>
                            <div class="cnm-fb-history-list" id="cnmFbRecentList"></div>
                        </section>
                    </aside>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- MODAL 1: Mission Picker (Scheduled Today / Other Scheduled Days / Unscheduled / Study Something Else) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbPickerModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbPickerTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <h2 id="cnmFbPickerTitle">Choose a mission</h2>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbClosePickerBtn" aria-label="Close mission picker">&#10005;</button>
        </div>
        <div class="cnm-fb-modal-body" id="cnmFbPickerBody"></div>
        <div class="cnm-fb-modal-foot">
            <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbChooseStandaloneFromModalBtn">Study something else (standalone)</button>
            <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelPickerBtn">Cancel</button>
        </div>
    </div>
</div>

<!-- MODAL 2: Quick Distraction Logger (Never silently pauses timer) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbDistractionModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbDistractionTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <div>
                <h2 id="cnmFbDistractionTitle">Log distraction</h2>
                <span class="cnm-fb-running-indicator" id="cnmFbDistractionTimerBadge">&#9679; Timer running</span>
            </div>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbCloseDistractionBtn" aria-label="Close distraction logger">&#10005;</button>
        </div>
        <form id="cnmFbDistractionForm" class="cnm-fb-modal-body">
            <div class="cnm-zen-distract-chips-wrap">
                <span class="cnm-zen-distract-kicker">1-Tap Quick Tag (autofills category &amp; note)</span>
                <div class="cnm-fb-distraction-chips" id="cnmFbDistractionChips" role="group" aria-label="Quick micro-distraction tags">
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="phone" data-chip-note="Phone urge caught &amp; dismissed">&#128241; Phone Urge</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="unrelated_browsing" data-chip-note="Random thought parked for later">&#128173; Random Thought</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="tiredness" data-chip-note="Brief fatigue dip">&#128564; Fatigue</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="difficulty" data-chip-note="Stuck on concept — need quick reset">&#10067; Concept Stuck</button>
                </div>
            </div>
            <fieldset class="cnm-fb-fieldset">
                <legend>What pulled your attention?</legend>
                <div class="cnm-fb-radio-list">
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="phone" checked><span>Phone / social media</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="interruption"><span>Noise / interruption</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="unrelated_browsing"><span>Unrelated browsing / wandering thoughts</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="difficulty"><span>Difficulty with the work</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="tiredness"><span>Tiredness</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="other"><span>Other</span></label>
                </div>
            </fieldset>
            <div class="cnm-fb-field">
                <label for="cnmFbDistractionNote">Optional note (private, max 200 chars)</label>
                <textarea id="cnmFbDistractionNote" class="cnm-fb-textarea" rows="2" maxlength="200" placeholder="Quick note so you can let it go and return to work..."></textarea>
            </div>
            <div class="cnm-fb-modal-stack-actions">
                <button type="submit" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSubmitDistractionBtn">Log and return</button>
                <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbLogAndPauseBtn">Pause block</button>
            </div>
            <p class="cnm-fb-hint">Logging a distraction does not pause the timer or reduce your rewards.</p>
        </form>
    </div>
</div>

<!-- MODAL 3: Record Linked Daily Mission Outcome (Reuses Daily Missions /task/outcome & recovery contract without double-counting minutes) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbMissionOutcomeModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbMissionOutcomeTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <div>
                <h2 id="cnmFbMissionOutcomeTitle">Record mission outcome</h2>
                <p class="cnm-fb-hint" id="cnmFbOutcomeMissionTitle"></p>
            </div>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbCloseMissionOutcomeBtn" aria-label="Close mission outcome modal">&#10005;</button>
        </div>
        <form id="cnmFbMissionOutcomeForm" class="cnm-fb-modal-body" novalidate>
            <p class="cnm-fb-inline-notice">Your timer-recorded Focus Block minutes are already saved separately and will not be double-counted as manual study time.</p>

            <fieldset class="cnm-fb-fieldset">
                <legend>Academic / task outcome</legend>
                <div class="cnm-fb-radio-list" role="radiogroup" aria-label="Mission outcome choices">
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="completed" id="cnmFbChoiceCompleted" checked><span>Completed (met completion criterion)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="partial" id="cnmFbChoicePartial"><span>Partially completed (adjust remaining work)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="blocked" id="cnmFbChoiceBlocked"><span>Blocked (record blocker &amp; next action)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="could_not_start" id="cnmFbChoiceCouldNotStart"><span>Couldn&rsquo;t start mission work</span></label>
                </div>
            </fieldset>

            <!-- Panel A: Completed -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelCompleted">
                <div class="cnm-fb-criterion-box" id="cnmFbCriterionConfirmWrap" hidden>
                    <label class="cnm-fb-check-row" for="cnmFbConfirmCriterionInput">
                        <input type="checkbox" id="cnmFbConfirmCriterionInput" checked>
                        <span><strong>Completion criterion met:</strong> <span id="cnmFbCriterionConfirmText"></span></span>
                    </label>
                </div>
            </div>

            <!-- Panel B: Partially Completed (No hard-coded 30m remainder; supports any 5..480m or untimed) -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelPartial" hidden>
                <div class="cnm-fb-form-row">
                    <div class="cnm-fb-field">
                        <label for="cnmFbPartialCompletedMins">Effort completed now (min, optional)</label>
                        <input type="number" class="cnm-fb-input" id="cnmFbPartialCompletedMins" min="0" max="480" step="5" placeholder="e.g. 25">
                    </div>
                    <div class="cnm-fb-field">
                        <label for="cnmFbPartialRemainingMins">Remaining effort (min)</label>
                        <input type="number" class="cnm-fb-input" id="cnmFbPartialRemainingMins" min="5" max="480" step="5" placeholder="e.g. 25">
                        <label class="cnm-fb-check-row" for="cnmFbPartialRemainingUntimed">
                            <input type="checkbox" id="cnmFbPartialRemainingUntimed">
                            <span>Leave remaining work untimed</span>
                        </label>
                    </div>
                </div>
                <div class="cnm-fb-field">
                    <label for="cnmFbPartialNextStep">Next step for remaining work (optional)</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbPartialNextStep" maxlength="220" placeholder="e.g. Finish remaining numericals without hints">
                </div>
            </div>

            <!-- Panel C: Blocked -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelBlocked" hidden>
                <div class="cnm-fb-field">
                    <label for="cnmFbBlockedReason">What blocked you? (optional, private)</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbBlockedReason" maxlength="220" placeholder="e.g. Missing prerequisite derivation">
                </div>
                <div class="cnm-fb-field">
                    <label for="cnmFbBlockedNextAction">Useful next action</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbBlockedNextAction" maxlength="220" placeholder="e.g. Watch 15m concept recap first, then retry">
                    <div class="cnm-fb-suggest-chips" aria-label="Suggested next actions">
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Review prerequisite concept first">Review prerequisite concept</button>
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Log specific doubt for mentor/faculty">Log doubt for mentor</button>
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Break into a 25-minute starter Focus Block">Break into 25m Focus Block</button>
                    </div>
                </div>
            </div>

            <!-- Shared Reschedule / Placement Picker for Partial, Blocked & Couldn't Start -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelReschedule" hidden>
                <div class="cnm-fb-field">
                    <label for="cnmFbRemainingScheduleMode">Where should the remaining work go?</label>
                    <select class="cnm-fb-select" id="cnmFbRemainingScheduleMode">
                        <option value="keep">Keep on current placement</option>
                        <option value="date">Schedule on a specific day</option>
                        <option value="unscheduled">Leave unscheduled</option>
                    </select>
                </div>
                <div class="cnm-fb-form-row" id="cnmFbRemainingDateRow" hidden>
                    <div class="cnm-fb-field">
                        <label for="cnmFbRemainingTargetDate">Target day (with capacity)</label>
                        <select class="cnm-fb-select" id="cnmFbRemainingTargetDate"></select>
                    </div>
                    <div class="cnm-fb-field">
                        <label for="cnmFbRemainingCustomDate">Or pick any calendar date</label>
                        <input type="date" class="cnm-fb-input" id="cnmFbRemainingCustomDate">
                    </div>
                </div>
            </div>

            <div class="cnm-fb-field">
                <label for="cnmFbOutcomeStudyDate">Study / completion date</label>
                <input type="date"
                       class="cnm-fb-input"
                       id="cnmFbOutcomeStudyDate"
                       value="<?php echo esc_attr((string) ($vm['today_date'] ?? '')); ?>"
                       max="<?php echo esc_attr((string) ($vm['today_date'] ?? '')); ?>">
            </div>

            <div class="cnm-fb-field">
                <label for="cnmFbOutcomeNote">Outcome note (optional, private)</label>
                <textarea id="cnmFbOutcomeNote" class="cnm-fb-textarea" rows="2" maxlength="500" placeholder="Summary of problems solved or remaining work..."></textarea>
            </div>

            <div class="cnm-fb-form-error" id="cnmFbOutcomeFormError" role="alert" hidden></div>

            <div class="cnm-fb-modal-foot">
                <button type="submit" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSubmitMissionOutcomeBtn">Save mission outcome</button>
                <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelMissionOutcomeBtn">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script type="application/json" id="cnmFbInitialData"><?php echo wp_json_encode($vm); ?></script>
<?php if ($status === 'ok' && !empty($vm)): ?>
    <?php cnm_enqueue_print_script('js/refocus-focus-blocks.js', 'cnm-refocus-focus-blocks', [], true); ?>
    <script>
    (function () {
        'use strict';

        var audioPills = document.querySelectorAll('[data-zen-audio]');
        var volSlider = document.getElementById('cnmZenAudioVolume');
        var volPctEl = document.getElementById('cnmZenAudioVolPct');
        var audioStatusEl = document.getElementById('cnmZenAudioStatus');
        var zenToggleBtn = document.getElementById('cnmZenToggleBtn');

        var ctx = null;
        var masterGain = null;
        var activeStoppers = [];
        var currentPreset = 'off';
        var currentVol = volSlider ? (Number(volSlider.value || 35) / 100) : 0.35;

        function ensureContext() {
            var AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return null;
            if (!ctx) {
                ctx = new AudioCtx();
                masterGain = ctx.createGain();
                masterGain.gain.setValueAtTime(0.0001, ctx.currentTime);
                masterGain.connect(ctx.destination);
            }
            if (ctx.state === 'suspended') {
                ctx.resume().catch(function () {});
            }
            return ctx;
        }

        function cleanupNodes() {
            while (activeStoppers.length > 0) {
                var fn = activeStoppers.pop();
                try { fn(); } catch (e) {}
            }
        }

        function createNoiseBuffer(audioCtx, mode) {
            var length = audioCtx.sampleRate * 3;
            var buffer = audioCtx.createBuffer(2, length, audioCtx.sampleRate);
            for (var ch = 0; ch < 2; ch++) {
                var out = buffer.getChannelData(ch);
                var lastOut = 0.0;
                var b0 = 0, b1 = 0, b2 = 0;
                for (var i = 0; i < length; i++) {
                    var white = Math.random() * 2 - 1;
                    if (mode === 'brown') {
                        lastOut = (lastOut + (0.02 * white)) / 1.02;
                        out[i] = lastOut * 3.2;
                    } else {
                        b0 = 0.99765 * b0 + white * 0.0990460;
                        b1 = 0.96300 * b1 + white * 0.2965164;
                        b2 = 0.57000 * b2 + white * 1.0526913;
                        out[i] = (b0 + b1 + b2 + white * 0.1848) * 0.14;
                    }
                }
            }
            return buffer;
        }

        function setPresetUI(preset) {
            for (var i = 0; i < audioPills.length; i++) {
                var btn = audioPills[i];
                var match = btn.getAttribute('data-zen-audio') === preset;
                btn.classList.toggle('is-active', match);
                btn.setAttribute('aria-pressed', match ? 'true' : 'false');
            }
            if (audioStatusEl) {
                var labelMap = {
                    off: 'Audio off',
                    brown: 'Playing · Warm Brown Noise',
                    rain: 'Playing · Soft Rain',
                    '40hz': 'Playing · 40Hz Deep Focus Hum'
                };
                audioStatusEl.textContent = labelMap[preset] || 'Audio off';
                audioStatusEl.setAttribute('data-active', preset === 'off' ? 'false' : 'true');
            }
        }

        function stopAudio() {
            currentPreset = 'off';
            if (ctx && masterGain) {
                try {
                    masterGain.gain.cancelScheduledValues(ctx.currentTime);
                    masterGain.gain.setTargetAtTime(0.0001, ctx.currentTime, 0.04);
                } catch (e) {}
            }
            setTimeout(function () {
                if (currentPreset === 'off') {
                    cleanupNodes();
                }
            }, 90);
            setPresetUI('off');
        }

        function startPreset(preset) {
            if (preset === 'off') {
                stopAudio();
                return;
            }
            var audioCtx = ensureContext();
            if (!audioCtx || !masterGain) {
                setPresetUI('off');
                if (audioStatusEl) audioStatusEl.textContent = 'Audio unavailable in browser';
                return;
            }

            cleanupNodes();
            currentPreset = preset;
            var now = audioCtx.currentTime;

            if (preset === 'brown') {
                var src = audioCtx.createBufferSource();
                src.buffer = createNoiseBuffer(audioCtx, 'brown');
                src.loop = true;
                var lpf = audioCtx.createBiquadFilter();
                lpf.type = 'lowpass';
                lpf.frequency.setValueAtTime(420, now);
                src.connect(lpf);
                lpf.connect(masterGain);
                src.start(now);
                activeStoppers.push(function () { src.stop(); src.disconnect(); lpf.disconnect(); });
            } else if (preset === 'rain') {
                var rainSrc = audioCtx.createBufferSource();
                rainSrc.buffer = createNoiseBuffer(audioCtx, 'pink');
                rainSrc.loop = true;
                var bpf = audioCtx.createBiquadFilter();
                bpf.type = 'bandpass';
                bpf.frequency.setValueAtTime(1150, now);
                bpf.Q.setValueAtTime(0.65, now);
                var rainGain = audioCtx.createGain();
                rainGain.gain.setValueAtTime(0.75, now);
                var lfo = audioCtx.createOscillator();
                var lfoDepth = audioCtx.createGain();
                lfo.frequency.setValueAtTime(0.18, now);
                lfoDepth.gain.setValueAtTime(0.14, now);
                lfo.connect(lfoDepth);
                lfoDepth.connect(rainGain.gain);
                rainSrc.connect(bpf);
                bpf.connect(rainGain);
                rainGain.connect(masterGain);
                rainSrc.start(now);
                lfo.start(now);
                activeStoppers.push(function () {
                    rainSrc.stop(); lfo.stop();
                    rainSrc.disconnect(); bpf.disconnect(); rainGain.disconnect(); lfo.disconnect(); lfoDepth.disconnect();
                });
            } else if (preset === '40hz') {
                var oscL = audioCtx.createOscillator();
                var oscR = audioCtx.createOscillator();
                var oscSub = audioCtx.createOscillator();
                var merger = audioCtx.createChannelMerger(2);
                var gBin = audioCtx.createGain();
                var gSub = audioCtx.createGain();
                oscL.type = 'sine';
                oscR.type = 'sine';
                oscSub.type = 'sine';
                oscL.frequency.setValueAtTime(200, now);
                oscR.frequency.setValueAtTime(240, now);
                oscSub.frequency.setValueAtTime(80, now);
                gBin.gain.setValueAtTime(0.28, now);
                gSub.gain.setValueAtTime(0.14, now);
                oscL.connect(merger, 0, 0);
                oscR.connect(merger, 0, 1);
                merger.connect(gBin);
                gBin.connect(masterGain);
                oscSub.connect(gSub);
                gSub.connect(masterGain);
                oscL.start(now);
                oscR.start(now);
                oscSub.start(now);
                activeStoppers.push(function () {
                    oscL.stop(); oscR.stop(); oscSub.stop();
                    oscL.disconnect(); oscR.disconnect(); oscSub.disconnect();
                    merger.disconnect(); gBin.disconnect(); gSub.disconnect();
                });
            }

            masterGain.gain.cancelScheduledValues(now);
            masterGain.gain.setTargetAtTime(Math.max(0.02, currentVol * 0.45), now, 0.08);
            setPresetUI(preset);
        }

        for (var i = 0; i < audioPills.length; i++) {
            audioPills[i].addEventListener('click', function () {
                var target = this.getAttribute('data-zen-audio') || 'off';
                if (target === 'off' || target === currentPreset) {
                    stopAudio();
                } else {
                    startPreset(target);
                }
            });
        }

        if (volSlider) {
            volSlider.addEventListener('input', function () {
                var pct = Math.max(5, Math.min(100, Number(volSlider.value || 35)));
                currentVol = pct / 100;
                if (volPctEl) volPctEl.textContent = pct + '%';
                if (ctx && masterGain && currentPreset !== 'off') {
                    masterGain.gain.setTargetAtTime(Math.max(0.02, currentVol * 0.45), ctx.currentTime, 0.05);
                }
            });
        }

        function setZenMode(enabled) {
            document.body.classList.toggle('cnm-fb-zen-active', !!enabled);
            if (zenToggleBtn) {
                zenToggleBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
                zenToggleBtn.innerHTML = enabled ? '&#10005; Exit Zen Mode' : '&#127756; Zen Fullscreen Mode';
            }
            if (enabled) {
                if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                    try {
                        var req = document.documentElement.requestFullscreen();
                        if (req && typeof req.catch === 'function') req.catch(function () {});
                    } catch (e) {}
                }
            } else if (document.fullscreenElement && document.exitFullscreen) {
                try {
                    var ex = document.exitFullscreen();
                    if (ex && typeof ex.catch === 'function') ex.catch(function () {});
                } catch (e) {}
            }
        }

        if (zenToggleBtn) {
            zenToggleBtn.addEventListener('click', function () {
                var isOn = document.body.classList.contains('cnm-fb-zen-active');
                setZenMode(!isOn);
            });
        }

        document.addEventListener('fullscreenchange', function () {
            if (!document.fullscreenElement && document.body.classList.contains('cnm-fb-zen-active')) {
                setZenMode(false);
            }
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && document.body.classList.contains('cnm-fb-zen-active')) {
                setZenMode(false);
            }
        });

        // Synchronize SVG radial progress ring + Deep Focus Momentum badge + auto-stop audio on pause/end
        var progressCircle = document.getElementById('cnmZenProgressCircle');
        var ringPctEl = document.getElementById('cnmZenRingPct');
        var momentumBadge = document.getElementById('cnmZenMomentumBadge');
        var momentumText = document.getElementById('cnmZenMomentumText');
        var activeSection = document.getElementById('cnmFbActiveSection');
        var remClockEl = document.getElementById('cnmFbRemainingClock');
        var plannedLabelEl = document.getElementById('cnmFbPlannedLabel');
        var activeStateBadge = document.getElementById('cnmFbActiveStateBadge');
        var wasRunning = false;
        var CIRCUMFERENCE = 540.35;

        function parseClockSeconds(str) {
            var m = String(str || '').trim().match(/^(\d+):(\d{2})$/);
            if (!m) return null;
            return (parseInt(m[1], 10) * 60) + parseInt(m[2], 10);
        }

        function parsePlannedSeconds(str) {
            var m = String(str || '').match(/(\d+)\s*min/i);
            if (!m) return null;
            return Math.max(60, parseInt(m[1], 10) * 60);
        }

        var isSyncingZen = false;
        var observer = null;

        function observeZenSources() {
            if (!observer) return;
            if (activeSection) observer.observe(activeSection, { attributes: true, attributeFilter: ['hidden'] });
            if (activeStateBadge) observer.observe(activeStateBadge, { attributes: true, attributeFilter: ['data-state'] });
            if (remClockEl) observer.observe(remClockEl, { childList: true, characterData: true, subtree: true });
            if (plannedLabelEl) observer.observe(plannedLabelEl, { childList: true, characterData: true, subtree: true });
        }

        function syncZenTelemetry() {
            if (isSyncingZen) return;
            isSyncingZen = true;
            if (observer) observer.disconnect();
            try {
                var isVisible = !!(activeSection && !activeSection.hidden);
                var st = activeStateBadge ? activeStateBadge.getAttribute('data-state') : 'active';
                var isRunning = isVisible && st !== 'paused';

                if (wasRunning && !isRunning && currentPreset !== 'off') {
                    stopAudio();
                }
                wasRunning = isRunning;

                if (momentumBadge && momentumText) {
                    var targetState = st === 'paused' ? 'paused' : 'active';
                    var targetTxt = st === 'paused'
                        ? 'Paused · Deep Focus preserved'
                        : 'Deep Focus Momentum · Locked In';
                    if (momentumBadge.getAttribute('data-state') !== targetState) {
                        momentumBadge.setAttribute('data-state', targetState);
                    }
                    if (momentumText.textContent !== targetTxt) {
                        momentumText.textContent = targetTxt;
                    }
                }

                if (progressCircle && ringPctEl && remClockEl && plannedLabelEl) {
                    var rem = parseClockSeconds(remClockEl.textContent);
                    var total = parsePlannedSeconds(plannedLabelEl.textContent);
                    if (rem !== null && total !== null && total > 0) {
                        // Invert to % elapsed so ring fills up as block progresses
                        var elapsedRatio = Math.max(0, Math.min(1, 1 - (rem / total)));
                        var offsetStr = (CIRCUMFERENCE * (1 - elapsedRatio)).toFixed(2);
                        var pctStr = Math.round(elapsedRatio * 100) + '%';
                        if (progressCircle.getAttribute('stroke-dashoffset') !== offsetStr) {
                            progressCircle.setAttribute('stroke-dashoffset', offsetStr);
                        }
                        if (ringPctEl.textContent !== pctStr) {
                            ringPctEl.textContent = pctStr;
                        }
                    }
                }
            } finally {
                observeZenSources();
                isSyncingZen = false;
            }
        }

        if (activeSection) {
            observer = new MutationObserver(syncZenTelemetry);
            syncZenTelemetry();
        }

        var pauseBtn = document.getElementById('cnmFbPauseBtn');
        var finishBtn = document.getElementById('cnmFbFinishBtn');
        if (pauseBtn) pauseBtn.addEventListener('click', stopAudio);
        if (finishBtn) finishBtn.addEventListener('click', stopAudio);
        window.addEventListener('pagehide', stopAudio);
        window.addEventListener('beforeunload', stopAudio);

        // Quick Micro-Distraction Tag Chips autofill
        var chipButtons = document.querySelectorAll('[data-chip-cat]');
        var noteInput = document.getElementById('cnmFbDistractionNote');
        for (var c = 0; c < chipButtons.length; c++) {
            chipButtons[c].addEventListener('click', function () {
                var cat = this.getAttribute('data-chip-cat') || 'other';
                var noteTag = this.getAttribute('data-chip-note') || '';
                for (var k = 0; k < chipButtons.length; k++) {
                    chipButtons[k].classList.toggle('is-selected', chipButtons[k] === this);
                }
                var radio = document.querySelector('input[name="distraction_category"][value="' + cat + '"]');
                if (radio) {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (noteInput && noteTag) {
                    var existing = (noteInput.value || '').trim();
                    var isPrevAuto = false;
                    for (var k2 = 0; k2 < chipButtons.length; k2++) {
                        if (existing === (chipButtons[k2].getAttribute('data-chip-note') || '').trim()) {
                            isPrevAuto = true;
                            break;
                        }
                    }
                    if (!existing || isPrevAuto) {
                        noteInput.value = noteTag;
                    }
                    noteInput.focus();
                }
            });
        }
        // Phase B: Deep Focus Lock-In Banner & Earned Micro-Celebration on confirmed save
        var lockInBanner = document.getElementById('cnmFocusLockInBanner');
        var fbMain = document.getElementById('cnmFbMainContent');
        var lastConnState = '';
        function syncFocusLockInState() {
            if (!fbMain) return;
            var activeEl = fbMain.querySelector('[data-session-state="running"], [data-state="running"], .is-running');
            var shouldHide = !activeEl;
            if (lockInBanner && lockInBanner.hidden !== shouldHide) {
                lockInBanner.hidden = shouldHide;
            }
            var connBadge = document.getElementById('cnmFbConnStatusBadge');
            var connText = document.getElementById('cnmFbConnStatusText');
            var curText = connText ? (connText.textContent || '').trim() : '';
            if (connBadge && curText && curText !== lastConnState) {
                if (/logged|completed|saved to win vault/i.test(curText) && lastConnState !== '' && typeof window.cnmCelebrateWin === 'function') {
                    window.cnmCelebrateWin({
                        title: 'Focus Block Logged \u2713',
                        subtext: 'Confirmed deep-work time added to Win Vault.',
                        tone: 'emerald'
                    });
                }
                lastConnState = curText;
            }
        }
        if (fbMain && typeof MutationObserver === 'function') {
            new MutationObserver(syncFocusLockInState).observe(fbMain, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['data-session-state', 'data-state', 'class']
            });
        }
        syncFocusLockInState();
        // Sync default focus duration, soundscape, and volume from CNM_STUDENT_PREFS
        function applyFocusBlockPrefs(prefs) {
            if (!prefs || typeof prefs !== 'object') return;
            var r = prefs.study_rhythm || {};
            var t = prefs.tools || {};
            var mins = parseInt(r.default_focus_minutes, 10);
            if ((mins === 25 || mins === 50 || mins === 90) && !window.location.search.includes('suggested_duration=')) {
                var durBtn = document.querySelector('[data-duration="' + mins + '"], [data-fb-duration="' + mins + '"]');
                if (durBtn && !durBtn.classList.contains('is-active')) { durBtn.click(); }
            }
            if (t.focus_soundscape) {
                var sndBtn = document.querySelector('[data-soundscape="' + t.focus_soundscape + '"], [data-ambient="' + t.focus_soundscape + '"]');
                if (sndBtn && !sndBtn.classList.contains('is-active')) { sndBtn.setAttribute('data-pref-default', '1'); }
            }
            if (typeof t.focus_volume === 'number') {
                var volEl = document.querySelector('input[type="range"][id*="Volume"], input[type="range"][id*="volume"]');
                if (volEl) { volEl.value = String(t.focus_volume); }
            }
        }
        document.addEventListener('DOMContentLoaded', function () {
            if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs) {
                applyFocusBlockPrefs(window.CNM_STUDENT_PREFS.prefs);
            }
        });
        window.addEventListener('cnm:prefs-changed', function (e) {
            if (e && e.detail) applyFocusBlockPrefs(e.detail);
        });
    })();
    </script>
<?php endif; ?>
<?php
$fbMicroRewardsDisk = dirname(__DIR__, 3) . '/assets/js/cnm-micro-rewards.js';
$fbMicroRewardsVer  = is_file($fbMicroRewardsDisk) ? (string) filemtime($fbMicroRewardsDisk) : '1.0.0';
$fbPluginMainFile   = dirname(__DIR__, 3) . '/cnm-dashboard.php';
$fbMicroRewardsUrl  = add_query_arg('ver', $fbMicroRewardsVer, plugins_url('assets/js/cnm-micro-rewards.js', $fbPluginMainFile));
?>
<?php cnm_enqueue_print_script('js/cnm-micro-rewards.js', 'cnm-micro-rewards', [], true); ?>
</body>
</html>
