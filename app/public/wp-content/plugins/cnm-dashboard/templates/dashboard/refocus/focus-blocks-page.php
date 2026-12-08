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
                    <section id="cnmFocusReactorCharts" class="cnm-gchart-grid cnm-gamified-only cnm-mb-4" aria-label="Focus Reactor Visual Telemetry">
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
                            <p class="cnm-gchart-sub cnm-mt-2 cnm-fs-sm cnm-opacity-85">
                                <?php echo esc_html($fbTodayMins >= $fbDailyGoalMins ? 'Daily 120 min deep-work target reached · Pauses excluded.' : ('Target: ' . $fbDailyGoalMins . ' min confirmed deep work today · Pauses excluded.')); ?>
                            </p>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Deep Focus Lock-In Banner (Visible while a focus session is running) -->
                <div class="cnm-focus-lockin-banner" id="cnmFocusLockInBanner" role="status" aria-live="polite" hidden>
                    <span>Deep Focus Active &middot; Stay in the Arena</span>
                    <span class="cnm-fs-sm cnm-u-color-secondary cnm-u-font-semi">One uninterrupted block protects your clarity.</span>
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

                <?php require __DIR__ . '/partials/focus-blocks-workspace.php'; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php require __DIR__ . '/partials/focus-blocks-modals.php'; ?>

<script type="application/json" id="cnmFbInitialData"><?php echo wp_json_encode($vm); ?></script>
<?php if ($status === 'ok' && !empty($vm)): ?>
    <?php cnm_enqueue_print_script('js/refocus-focus-blocks.js', 'cnm-refocus-focus-blocks', [], true); ?>
    <?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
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
