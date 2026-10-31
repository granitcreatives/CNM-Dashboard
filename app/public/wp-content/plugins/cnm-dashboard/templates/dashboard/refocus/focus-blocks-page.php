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
$fbJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-focus-blocks.js';
$fbJsVer = is_file($fbJsDiskPath) ? (string) filemtime($fbJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$fbCssUrl = add_query_arg('ver', $fbCssVer, plugins_url('assets/css/refocus-focus-blocks.css', $pluginMainFile));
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
$suggestedMins = (int) ($ready['suggested_duration_minutes'] ?? 90);
$suggestionLabel = (string) ($ready['duration_suggestion_label'] ?? '90 min default · Adjust anytime.');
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
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Focus Blocks — CNM Student Workspace</title>
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($fbCssUrl); ?>">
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

    <!-- Program Navigation Rail (Strictly ONLY Focus Blocks is active) -->
    <aside class="cnm-rh-rail" id="cnmRhNavDrawer" aria-label="REFOCUS program navigation">
        <div class="cnm-rh-rail-top">
            <a class="cnm-rh-brand" href="<?php echo esc_url($isParentView ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus')) : site_url('/dashboard/refocus')); ?>">
                <span class="cnm-rh-brand-mark">CNM</span>
                <span class="cnm-rh-brand-sub">SYSTEM LABS</span>
                <span class="cnm-rh-brand-prog">REFOCUS</span>
            </a>
            <button type="button" class="cnm-rh-drawer-close" id="cnmRhDrawerCloseBtn" aria-label="Close program menu">
                &#10005; Close
            </button>
        </div>

        <a class="cnm-rh-back-workspace" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
            <span aria-hidden="true">&larr;</span>
            <span><?php echo esc_html((string) $backWorkspace['label']); ?></span>
        </a>

        <div class="cnm-rh-overview-wrap">
            <?php if (!empty($overviewNav['accessible'])): ?>
                <a class="cnm-rh-nav-link"
                   href="<?php echo esc_url((string) $overviewNav['url']); ?>"
                   data-rh-nav-key="overview">
                    <?php echo $renderNavIcon('overview'); ?>
                    <span><?php echo esc_html((string) $overviewNav['label']); ?></span>
                </a>
            <?php else: ?>
                <div class="cnm-rh-nav-disabled" aria-disabled="true">
                    <span class="cnm-rh-nav-disabled-left">
                        <?php echo $renderNavIcon('overview'); ?>
                        <span><?php echo esc_html((string) $overviewNav['label']); ?></span>
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($navGroups)): ?>
            <nav class="cnm-rh-nav-groups" aria-label="REFOCUS tools">
                <?php foreach ($navGroups as $group): ?>
                    <div class="cnm-rh-nav-group">
                        <div class="cnm-rh-nav-heading"><?php echo esc_html((string) ($group['heading'] ?? '')); ?></div>
                        <?php foreach (($group['items'] ?? []) as $item): ?>
                            <?php $isActiveItem = (($item['key'] ?? '') === 'focus_blocks'); ?>
                            <?php if (!empty($item['accessible'])): ?>
                                <a class="cnm-rh-nav-link<?php echo $isActiveItem ? ' is-active' : ''; ?>"
                                   href="<?php echo esc_url((string) $item['url']); ?>"
                                   data-rh-nav-key="<?php echo esc_attr((string) $item['key']); ?>"
                                   <?php echo $isActiveItem ? 'aria-current="page"' : ''; ?>>
                                    <?php echo $renderNavIcon((string) $item['key']); ?>
                                    <span><?php echo esc_html((string) $item['label']); ?></span>
                                </a>
                            <?php else: ?>
                                <div class="cnm-rh-nav-disabled"
                                     aria-disabled="true"
                                     title="<?php echo esc_attr((string) ($item['unavailable_reason'] ?? 'Unavailable')); ?>">
                                    <span class="cnm-rh-nav-disabled-left">
                                        <?php echo $renderNavIcon((string) $item['key']); ?>
                                        <span><?php echo esc_html((string) $item['label']); ?></span>
                                    </span>
                                    <span><?php echo esc_html((string) ($item['unavailable_badge'] ?? 'Unavailable')); ?></span>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <div class="cnm-rh-rail-footer">
            <a class="cnm-rh-workspace-footer-link" href="<?php echo esc_url((string) $footerWorkspace['url']); ?>">
                <span class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($studentInitials); ?></span>
                <span><?php echo esc_html((string) $footerWorkspace['label']); ?> &rsaquo;</span>
            </a>
        </div>
    </aside>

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
                        <h1 class="cnm-fb-page-title">Focus Blocks</h1>
                        <p class="cnm-fb-page-subtitle">Choose one task. Protect time for it.</p>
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
                                        <input type="text" id="cnmFbStandaloneChapter" class="cnm-fb-input" maxlength="160" placeholder="e.g. Rotational Dynamics">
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
                                    <button type="button" class="cnm-fb-dur-btn" id="btnDuration25" data-duration-preset="25">25 min</button>
                                    <button type="button" class="cnm-fb-dur-btn" id="btnDuration45" data-duration-preset="45">45 min</button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 60 ? ' active' : ''; ?>" id="btnDuration60" data-duration-preset="60">60 min</button>
                                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 90 ? ' active' : ''; ?>" id="btnDuration90" data-duration-preset="90">90 min</button>
                                    <button type="button" class="cnm-fb-dur-btn" id="btnDurationCustom" data-duration-preset="custom">Custom</button>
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

                            <!-- Typographic Timer Readout (No decorative ring) -->
                            <div class="cnm-fb-timer-box" id="cnmFbTimerBox">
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
    <script src="<?php echo esc_url($fbJsUrl); ?>" defer></script>
<?php endif; ?>
</body>
</html>
