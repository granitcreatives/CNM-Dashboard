<?php
/**
 * Template: REFOCUS Strategy Sessions v1
 *
 * Canonical Routes:
 * - /dashboard/refocus/strategy-sessions
 * - /dashboard/refocus/strategy-sessions/{session_id}
 *
 * Connected Stores:
 * - Strategy lessons & metadata: wp_cnm_courses, wp_cnm_course_lessons, wp_cnm_strategy_session_specs
 * - Playback resume & watched coverage: wp_cnm_lecture_progress
 * - Timestamped moments & doubts: wp_cnm_lesson_bookmarks, wp_cnm_doubts
 * - Strategy exercises, trials & follow-ups: wp_cnm_strategy_applications
 * - Canonical study plan: wp_cnm_universal_tool_states (tool_type = 'power_planner', instance_key = 'default')
 *
 * Variables injected by RefocusStrategySessionsController:
 * @var array<string, mixed> $strategy_envelope
 * @var string               $rest_base_url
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
$ssCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-strategy-sessions.css';
$ssCssVer = is_file($ssCssDiskPath) ? (string) filemtime($ssCssDiskPath) : '1.0.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$ssJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-strategy-sessions.js';
$ssJsVer = is_file($ssJsDiskPath) ? (string) filemtime($ssJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$ssCssUrl = add_query_arg('ver', $ssCssVer, plugins_url('assets/css/refocus-strategy-sessions.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$ssJsUrl = add_query_arg('ver', $ssJsVer, plugins_url('assets/js/refocus-strategy-sessions.js', $pluginMainFile));

$status = (string) ($strategy_envelope['status'] ?? 'ok');
$canEdit = !empty($strategy_envelope['can_edit']);
$student = is_array($strategy_envelope['student'] ?? null) ? $strategy_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($strategy_envelope['navigation'] ?? null) ? $strategy_envelope['navigation'] : [];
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

$workspace = is_array($strategy_envelope['workspace'] ?? null) ? $strategy_envelope['workspace'] : null;

$strategyBaseUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/strategy-sessions'))
    : site_url('/dashboard/refocus/strategy-sessions');
$weeklyPlannerUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
    : site_url('/dashboard/refocus/weekly-planner');
$dailyMissionsUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
    : site_url('/dashboard/refocus/daily-missions');

$currentLoginReturnUrl = site_url('/dashboard/refocus/strategy-sessions');
if (!empty($workspace['requested_session_id'])) {
    $currentLoginReturnUrl = site_url('/dashboard/refocus/strategy-sessions/' . (int) $workspace['requested_session_id']);
}
if (!empty($_SERVER['QUERY_STRING'])) {
    $currentLoginReturnUrl .= '?' . sanitize_text_field(wp_unslash((string) $_SERVER['QUERY_STRING']));
}

$renderNavIcon = static function (string $key): string {
    return match ($key) {
        'overview' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>',
        'rank_snapshot' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V10"/><path d="M12 20V4"/><path d="M18 20v-6"/></svg>',
        'blueprint' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
        'weekly_planner' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'daily_missions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>',
        'focus_blocks' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5"/><path d="M9 2h6"/></svg>',
        'mock_autopsy' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>',
        'weekly_review' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V14"/><path d="M12 20V8"/><path d="M18 20V4"/></svg>',
        'strategy_sessions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><polygon points="10 9 15 12 10 15 10 9"/></svg>',
        'progress_wins' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
        default => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};

$bootPayload = [
    'status'             => $status,
    'can_edit'           => $canEdit,
    'is_parent_view'     => $isParentView,
    'student_id'         => $studentId,
    'student_name'       => $studentName,
    'base_page_url'      => $strategyBaseUrl,
    'weekly_planner_url' => $weeklyPlannerUrl,
    'daily_missions_url' => $dailyMissionsUrl,
    'rest_base_url'      => $rest_base_url,
    'rest_nonce'         => $rest_nonce,
    'login_url'          => wp_login_url($currentLoginReturnUrl),
    'workspace'          => $workspace,
];
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS &middot; Strategy Sessions &mdash; CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-strategy-sessions.css', 'cnm-refocus-strategy-sessions'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmSsMainContent">Skip to Strategy Sessions</a>

<div class="cnm-rh-shell"
     id="cnmSsShell"
     data-strategy-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-base-page-url="<?php echo esc_url($strategyBaseUrl); ?>"
     data-login-url="<?php echo esc_url(wp_login_url($currentLoginReturnUrl)); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'strategy_sessions';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">
        <!-- Mobile Header: Hamburger on the left, followed by CNM REFOCUS (Section 2) -->
        <header class="cnm-rh-mobile-topbar cnm-ss-mobile-topbar">
            <div class="cnm-ss-mobile-left">
                <button type="button"
                        class="cnm-rh-menu-btn cnm-ss-hamburger-btn"
                        id="cnmRhMenuBtn"
                        aria-expanded="false"
                        aria-controls="cnmRhNavDrawer"
                        aria-label="Open REFOCUS program menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                    </svg>
                </button>
                <div class="cnm-ss-mobile-brand" aria-label="CNM REFOCUS">
                    <span class="cnm-ss-mobile-brand-mark">CNM</span>
                    <span class="cnm-ss-mobile-brand-prog">REFOCUS</span>
                </div>
            </div>
            <div class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($studentInitials); ?></div>
        </header>

        <main class="cnm-ss-main" id="cnmSsMainContent">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-ss-state-card cnm-ss-state-restricted" id="cnmSsRestrictedCard" role="alert">
                    <div class="cnm-ss-eyebrow">PROGRAM ACCESS REQUIRED</div>
                    <h1 class="cnm-ss-page-title">Strategy Sessions requires an active REFOCUS entitlement</h1>
                    <p class="cnm-ss-body-copy">
                        <?php echo esc_html((string) ($strategy_envelope['error_message'] ?? 'Active REFOCUS program entitlement is required to access Strategy Sessions.')); ?>
                    </p>
                    <div class="cnm-ss-state-actions" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                        <a class="cnm-ss-btn cnm-ss-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            &larr; Return to Workspace
                        </a>
                    </div>
                </section>
            <?php elseif ($status === 'unavailable' || $workspace === null): ?>
                <section class="cnm-ss-state-card cnm-ss-state-unavailable" id="cnmSsUnavailableCard" role="alert">
                    <div class="cnm-ss-eyebrow">TEMPORARY SERVICE INTERRUPTION</div>
                    <h1 class="cnm-ss-page-title">Strategy Sessions is temporarily unavailable</h1>
                    <p class="cnm-ss-body-copy" id="cnmSsUnavailableMsg">
                        <?php echo esc_html((string) ($strategy_envelope['error_message'] ?? 'Strategy Sessions data could not be loaded right now. Your study records, plans, and saved exercises are untouched.')); ?>
                    </p>
                    <div class="cnm-ss-state-actions">
                        <button type="button" class="cnm-ss-btn cnm-ss-btn-primary" id="cnmSsRetryLoadBtn">
                            Retry Loading
                        </button>
                        <a class="cnm-ss-btn cnm-ss-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            &larr; Return to Workspace
                        </a>
                    </div>
                </section>
            <?php else: ?>
                <?php
                $ssHv = is_array($workspace['home_view'] ?? null) ? $workspace['home_view'] : [];
                $ssMv = is_array($workspace['methods_view'] ?? null) ? $workspace['methods_view'] : [];
                $ssActiveApps = is_array($ssMv['active_applications'] ?? null) ? $ssMv['active_applications'] : [];
                $ssHistoryApps = is_array($ssMv['history_applications'] ?? null) ? $ssMv['history_applications'] : [];
                $ssBrowse = is_array($ssHv['browse_sessions'] ?? null) ? $ssHv['browse_sessions'] : [];
                $ssCats = is_array($ssHv['categories'] ?? null) && !empty($ssHv['categories']) ? $ssHv['categories'] : ['All'];
                $ssSelectedCat = (string) ($ssHv['selected_category'] ?? 'All');

                $ssTotal = count($ssBrowse);
                $ssEngaged = 0;
                foreach ($ssBrowse as $sess) {
                    if (!is_array($sess)) continue;
                    $pb = is_array($sess['playback'] ?? null) ? $sess['playback'] : [];
                    if (!empty($pb['is_completed']) || !empty($pb['completed']) || !empty($pb['has_resume']) || (int) ($pb['resume_position_seconds'] ?? 0) > 0) {
                        $ssEngaged++;
                    }
                }
                $ssCovPct = $ssTotal > 0 ? (int) round(($ssEngaged / $ssTotal) * 100) : 0;
                ?>
                <?php if (empty($workspace['requested_session_id']) && empty($workspace['is_session_workspace'])): ?>
                <!-- Wave 2: Masterclass Tactical Deck Header -->
                <section class="cnm-w2-hud-card" id="cnmSsMasterclassHud" aria-label="Masterclass tactical deck">
                    <div class="cnm-w2-hud-head">
                        <div>
                            <div class="cnm-w2-eyebrow">Masterclass Tactical Deck</div>
                            <h2 class="cnm-w2-title">Apply evidence-backed methods inside your active study week</h2>
                        </div>
                        <span class="cnm-w2-pill cnm-w2-pill--gold" id="cnmSsActiveTrialsPill">
                            <?php echo esc_html(count($ssActiveApps) . ' Active Methods Trying'); ?>
                            <?php if (count($ssHistoryApps) > 0): ?>
                                &middot; <?php echo esc_html(count($ssHistoryApps) . ' logged'); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if (!$isParentView): ?>
                        <div style="margin-top: 12px;">
                            <a href="<?php echo esc_url($dailyMissionsUrl); ?>"
                               id="cnmStrategyTryTodayLink"
                               class="cnm-ss-btn cnm-ss-btn-primary"
                               style="min-height: 44px; display: inline-flex; align-items: center;">
                                Try This Method on Today's #1 Mission &rarr;
                            </a>
                        </div>
                    <?php endif; ?>
                    <div class="cnm-ss-hud-stats">
                        <div class="cnm-ss-cov-wrap">
                            <div class="cnm-ss-cov-head">
                                <span>Watched &amp; Resumed Coverage</span>
                                <span id="cnmSsCovStat"><?php echo esc_html($ssEngaged . ' / ' . $ssTotal . ' lessons (' . $ssCovPct . '%)'); ?></span>
                            </div>
                            <div class="cnm-ss-cov-track" role="progressbar" aria-label="Watched strategy sessions coverage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $ssCovPct); ?>">
                                <div class="cnm-ss-cov-fill" style="width: <?php echo esc_attr((string) $ssCovPct); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                    <?php if (count($ssCats) > 0): ?>
                        <div class="cnm-ss-hud-chips" id="cnmSsHudFilterChips" role="group" aria-label="Quick category filter">
                            <?php foreach ($ssCats as $catName): ?>
                                <?php $isActCat = strcasecmp((string) $catName, $ssSelectedCat) === 0; ?>
                                <button type="button"
                                        class="cnm-ss-hud-chip <?php echo $isActCat ? 'is-active' : ''; ?>"
                                        data-ss-hud-cat="<?php echo esc_attr((string) $catName); ?>"
                                        aria-pressed="<?php echo $isActCat ? 'true' : 'false'; ?>">
                                    <?php echo esc_html((string) $catName); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

                <div id="cnmSsAppRoot" class="cnm-ss-app-root"></div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmStrategySessionsBootData" type="application/json"><?php echo wp_json_encode($bootPayload); ?></script>
<?php cnm_enqueue_print_script('js/refocus-strategy-sessions.js', 'cnm-refocus-strategy-sessions', [], true); ?>
<script>
(function () {
    'use strict';
    var hud = document.getElementById('cnmSsMasterclassHud');
    var appRoot = document.getElementById('cnmSsAppRoot');
    if (!hud || !appRoot) return;

    var hudChips = hud.querySelectorAll('[data-ss-hud-cat]');
    var isSyncing = false;
    var obs = null;

    function syncActiveChip() {
        if (isSyncing) return;
        isSyncing = true;
        if (obs) obs.disconnect();
        try {
            var activeInner = appRoot.querySelector('[data-ss-action="filter-category"].is-active');
            if (activeInner) {
                var cat = (activeInner.getAttribute('data-category') || 'All').toLowerCase();
                for (var i = 0; i < hudChips.length; i++) {
                    var match = (hudChips[i].getAttribute('data-ss-hud-cat') || '').toLowerCase() === cat;
                    if (hudChips[i].classList.contains('is-active') !== match) {
                        hudChips[i].classList.toggle('is-active', match);
                    }
                    var pStr = match ? 'true' : 'false';
                    if (hudChips[i].getAttribute('aria-pressed') !== pStr) {
                        hudChips[i].setAttribute('aria-pressed', pStr);
                    }
                }
            }
        } finally {
            if (obs) obs.observe(appRoot, { childList: true, subtree: true });
            isSyncing = false;
        }
    }

    for (var i = 0; i < hudChips.length; i++) {
        hudChips[i].addEventListener('click', function () {
            var targetCat = this.getAttribute('data-ss-hud-cat') || 'All';
            for (var j = 0; j < hudChips.length; j++) {
                var act = hudChips[j] === this;
                hudChips[j].classList.toggle('is-active', act);
                hudChips[j].setAttribute('aria-pressed', act ? 'true' : 'false');
            }
            var innerBtn = null;
            var allInner = appRoot.querySelectorAll('[data-ss-action="filter-category"]');
            for (var k = 0; k < allInner.length; k++) {
                if ((allInner[k].getAttribute('data-category') || '').toLowerCase() === targetCat.toLowerCase()) {
                    innerBtn = allInner[k];
                    break;
                }
            }
            if (innerBtn) {
                innerBtn.click();
                var grid = document.getElementById('cnmSsBrowseSection');
                if (grid && grid.scrollIntoView) grid.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });
    }

    obs = new MutationObserver(syncActiveChip);
    obs.observe(appRoot, { childList: true, subtree: true });
    setTimeout(syncActiveChip, 100);
})();
</script>
</body>
</html>
