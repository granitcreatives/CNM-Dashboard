<?php
/**
 * Template: REFOCUS Daily Missions v1
 *
 * Route: /dashboard/refocus/daily-missions (aliases: /dashboard#daily-missions, /dashboard#refocus-missions)
 * Canonical Store: wp_cnm_universal_tool_states (tool_type = 'power_planner', tool_key = 'default')
 *
 * Variables injected by RefocusDailyMissionsController:
 * @var array<string, mixed> $missions_envelope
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
$dmCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-daily-missions.css';
$dmCssVer = is_file($dmCssDiskPath) ? (string) filemtime($dmCssDiskPath) : '1.0.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$dmJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-daily-missions.js';
$dmJsVer = is_file($dmJsDiskPath) ? (string) filemtime($dmJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$dmCssUrl = add_query_arg('ver', $dmCssVer, plugins_url('assets/css/refocus-daily-missions.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$dmJsUrl = add_query_arg('ver', $dmJsVer, plugins_url('assets/js/refocus-daily-missions.js', $pluginMainFile));

$status = (string) ($missions_envelope['status'] ?? 'ok');
$canEdit = !empty($missions_envelope['can_edit']);
$student = is_array($missions_envelope['student'] ?? null) ? $missions_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($missions_envelope['navigation'] ?? null) ? $missions_envelope['navigation'] : [];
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

$vm = is_array($missions_envelope['missions_view'] ?? null) ? $missions_envelope['missions_view'] : [];
$selectedDay = is_array($vm['selected_day'] ?? null) ? $vm['selected_day'] : [];
$clock = is_array($vm['clock'] ?? null) ? $vm['clock'] : [];
$summary = is_array($vm['summary'] ?? null) ? $vm['summary'] : [];
$allocSum = is_array($summary['allocated_time'] ?? null) ? $summary['allocated_time'] : [];
$recSum = is_array($summary['recorded_study_time'] ?? null) ? $summary['recorded_study_time'] : [];
$compSum = is_array($summary['completed_missions'] ?? null) ? $summary['completed_missions'] : [];
$availSum = is_array($summary['availability'] ?? null) ? $summary['availability'] : [];
$streakSum = is_array($summary['streak'] ?? null) ? $summary['streak'] : [];
$screenState = is_array($vm['screen_state'] ?? null) ? $vm['screen_state'] : [];
$links = is_array($vm['links'] ?? null) ? $vm['links'] : [];

$completionPct = isset($compSum['completion_pct']) && is_numeric($compSum['completion_pct'])
    ? max(0.0, min(100.0, round((float) $compSum['completion_pct'], 1)))
    : 0.0;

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
    <title>REFOCUS · Daily Missions — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-daily-missions.css', 'cnm-refocus-daily-missions'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmDmMainContent">Skip to Daily Missions</a>

<div class="cnm-rh-shell"
     id="cnmDmShell"
     data-missions-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-login-url="<?php echo esc_url(home_url('/login')); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'daily_missions';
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

        <main class="cnm-dm-main" id="cnmDmMainContent">
<?php if (empty($isParentView) && (!empty($is_trial_expired_readonly) || !empty($snapshot['is_trial_expired_readonly']) || !empty($missions_envelope['is_trial_expired_readonly']) || !empty($missions['is_trial_expired_readonly']) || !empty($focus_envelope['is_trial_expired_readonly']) || !empty($focus['is_trial_expired_readonly']) || !empty($pw_envelope['is_trial_expired_readonly']) || !empty($progress['is_trial_expired_readonly']) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-dm-state-card cnm-dm-state-card--error" id="cnmDmRestrictedCard" aria-labelledby="cnmDmRestrictedHeading">
                    <div class="cnm-dm-eyebrow">ACCESS RESTRICTED</div>
                    <h1 id="cnmDmRestrictedHeading" class="cnm-dm-state-title">REFOCUS Entitlement Required</h1>
                    <p class="cnm-dm-state-copy">
                        <?php echo esc_html((string) ($missions_envelope['error_message'] ?? 'Daily Missions requires an active REFOCUS program entitlement.')); ?>
                    </p>
                    <div class="cnm-dm-state-actions cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-items-center">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                        <a class="cnm-dm-btn cnm-dm-btn--gold" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to My workspace
                        </a>
                    </div>
                </section>

            <?php elseif ($status === 'unavailable' || empty($vm)): ?>
                <?php
                $unavailableErrorMsg = trim((string) ($missions_envelope['error_message'] ?? ''));
                ?>
                <section class="cnm-dm-state-card cnm-dm-state-card--error" id="cnmDmUnavailableCard" role="alert" aria-labelledby="cnmDmUnavailableHeading">
                    <div class="cnm-dm-eyebrow">SERVICE TEMPORARILY UNAVAILABLE</div>
                    <h1 id="cnmDmUnavailableHeading" class="cnm-dm-state-title">Could not load Daily Missions</h1>
                    <?php if ($unavailableErrorMsg !== ''): ?>
                        <p class="cnm-dm-state-copy">
                            <?php echo esc_html($unavailableErrorMsg); ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($unavailableErrorMsg === '' || stripos($unavailableErrorMsg, 'not an empty day') === false): ?>
                        <p class="cnm-dm-state-copy">
                            This is a loading error—not an empty day. Your saved plan and recorded outcomes are untouched.
                        </p>
                    <?php endif; ?>
                    <div class="cnm-dm-state-actions">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmUnavailableRetryBtn">
                            Retry loading Daily Missions
                        </button>
                        <a class="cnm-dm-btn cnm-dm-btn--ghost" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>">
                            Open Weekly Planner
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <?php if ($isParentView): ?>
                    <div class="cnm-dm-banner cnm-dm-banner--parent" id="cnmDmParentBanner" role="region" aria-label="Parent read-only mode">
                        <div>
                            <strong>Parent read-only view</strong> &middot; Viewing Daily Missions for <strong><?php echo esc_html($studentName); ?></strong>. Private student reflections, blocker notes, and execution controls are hidden.
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Midnight Rollover Notice -->
                <div class="cnm-dm-banner cnm-dm-banner--attention" id="cnmDmRolloverBanner" role="status" hidden>
                    <div class="cnm-dm-banner-body">
                        <strong>Midnight rollover detected:</strong>
                        <span id="cnmDmRolloverText">A new calendar day has begun in your timezone. Earlier unfinished work remains on its scheduled date until you move it.</span>
                    </div>
                    <div class="cnm-dm-banner-actions">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" id="cnmDmRolloverTodayBtn">Switch to Today</button>
                    </div>
                </div>

                <!-- Save / Session Expired / Lost-Response Reconciliation Banner -->
                <div class="cnm-dm-banner cnm-dm-banner--danger" id="cnmDmAlertBanner" role="alert" hidden>
                    <div class="cnm-dm-banner-body">
                        <strong id="cnmDmAlertTitle">Not saved</strong>
                        <span id="cnmDmAlertMessage">Your changes could not be saved yet. Your draft is preserved.</span>
                    </div>
                    <div class="cnm-dm-banner-actions" id="cnmDmAlertActions">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" id="cnmDmAlertRetryBtn">Retry save</button>
                        <a class="cnm-dm-btn cnm-dm-btn--secondary cnm-dm-btn--sm" id="cnmDmAlertLoginLink" href="<?php echo esc_url(home_url('/login')); ?>" target="_blank" rel="noopener" hidden>Sign in again</a>
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" id="cnmDmAlertDismissBtn">Dismiss</button>
                    </div>
                </div>

                <!-- Honest Browser Storage Availability Warning -->
                <div class="cnm-dm-banner cnm-dm-banner--attention" id="cnmDmStorageWarningBanner" role="status" hidden>
                    <div class="cnm-dm-banner-body">
                        <strong>Browser draft recovery unavailable:</strong> Local browser storage is disabled or full. Unsaved drafts remain in this tab until saved to your canonical planner, and will not persist if you close the tab before saving.
                    </div>
                </div>

                <!-- Pending Verified Local Draft Recovery Banner -->
                <div class="cnm-dm-banner cnm-dm-banner--info" id="cnmDmDraftRecoveryBanner" role="region" aria-label="Unsaved draft recovery" hidden>
                    <div class="cnm-dm-banner-body">
                        <strong>Unsaved draft recovered:</strong>
                        <span id="cnmDmDraftRecoveryText">You have an unsaved draft from earlier in this browser. It has not been saved to your plan yet.</span>
                    </div>
                    <div class="cnm-dm-banner-actions">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" id="cnmDmResumeDraftBtn">Resume draft</button>
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" id="cnmDmDiscardDraftBtn">Discard draft</button>
                    </div>
                </div>

                <!-- Undo Remove Banner -->
                <div class="cnm-dm-banner cnm-dm-banner--success" id="cnmDmUndoBanner" role="status" hidden>
                    <div class="cnm-dm-banner-body" id="cnmDmUndoText">Mission removed from your plan.</div>
                    <div class="cnm-dm-banner-actions">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" id="cnmDmUndoBtn">Undo</button>
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" id="cnmDmUndoDismissBtn" aria-label="Dismiss undo notice">&#10005;</button>
                    </div>
                </div>

                <!-- Top Header: Date, Navigation & Actions -->
                <header class="cnm-dm-header" id="cnmDmHeader">
                    <div class="cnm-dm-header-title-group">
                        <div class="cnm-dm-eyebrow-row">
                            <span class="cnm-dm-eyebrow">DAILY MISSIONS</span>
                            <span class="cnm-dm-day-badge" id="cnmDmRelativeBadge"><?php echo esc_html((string) ($selectedDay['relative_badge'] ?? 'Today')); ?></span>
                            <span class="cnm-dm-tz-badge" id="cnmDmTimezoneBadge" title="Student configured timezone"><?php echo esc_html((string) ($clock['timezone'] ?? 'Asia/Kolkata')); ?></span>
                            <?php
                            $streakStatus = (string) ($streakSum['status'] ?? 'ok');
                            $streakCurrentCount = (int) ($streakSum['current_streak'] ?? 0);
                            $streakFormatted = $streakStatus === 'unavailable'
                                ? 'Unavailable'
                                : (string) ($streakSum['formatted'] ?? ($streakCurrentCount . ($streakCurrentCount === 1 ? ' day' : ' days')));
                            ?>
                            <span class="cnm-dm-streak-badge<?php echo $streakStatus === 'unavailable' ? ' is-unavailable' : ''; ?>"
                                  id="cnmDmStreakBadge"
                                  data-streak-status="<?php echo esc_attr($streakStatus); ?>"
                                  title="Study consistency streak"><?php echo esc_html('Streak: ' . $streakFormatted); ?></span>
                            <span class="cnm-dm-sync-pill" id="cnmDmSyncStatusPill" data-sync-state="saved" role="status" aria-live="polite">Saved</span>
                        </div>
                        <h1 class="cnm-dm-page-title" id="cnmDmDateHeading">
                            <?php echo esc_html((string) ($selectedDay['date_heading'] ?? '')); ?>
                        </h1>
                    </div>

                    <div class="cnm-dm-header-controls">
                        <div class="cnm-dm-day-nav" role="group" aria-label="Calendar day navigation">
                            <button type="button"
                                    class="cnm-dm-btn cnm-dm-btn--nav"
                                    id="cnmDmPrevDayBtn"
                                    data-target-date="<?php echo esc_attr((string) ($selectedDay['prev_date'] ?? '')); ?>"
                                    aria-label="Previous day">
                                &larr; <span>Previous day</span>
                            </button>
                            <button type="button"
                                    class="cnm-dm-btn cnm-dm-btn--nav<?php echo !empty($selectedDay['is_today']) ? ' is-current-today' : ''; ?>"
                                    id="cnmDmTodayBtn"
                                    data-target-date="<?php echo esc_attr((string) ($selectedDay['today_date'] ?? '')); ?>"
                                    <?php echo !empty($selectedDay['is_today']) ? 'aria-current="date"' : ''; ?>>
                                Today
                            </button>
                            <button type="button"
                                    class="cnm-dm-btn cnm-dm-btn--nav"
                                    id="cnmDmNextDayBtn"
                                    data-target-date="<?php echo esc_attr((string) ($selectedDay['next_date'] ?? '')); ?>"
                                    aria-label="Next day">
                                <span>Next day</span> &rarr;
                            </button>
                        </div>

                        <div class="cnm-dm-header-actions">
                            <?php if ($canEdit): ?>
                                <button type="button" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmAddMissionBtn">
                                    + Add mission
                                </button>
                            <?php endif; ?>
                            <a class="cnm-dm-btn cnm-dm-btn--secondary" id="cnmDmOpenWeeklyPlannerLink" href="<?php echo esc_url((string) ($links['weekly_planner_url'] ?? site_url('/dashboard/refocus/weekly-planner'))); ?>">
                                Weekly Planner
                            </a>
                        </div>
                    </div>
                </header>

                <?php
                $hudOffset = round(138.23 * (1.0 - ($completionPct / 100.0)), 2);
                ?>
                <!-- Daily Execution HUD & Focus Mode -->
                <section class="cnm-dm-execution-hud" id="cnmDmExecutionHud" aria-label="Daily execution HUD and domino focus mode">
                    <div class="cnm-dm-hud-left">
                        <div class="cnm-dm-hud-ring-wrap" aria-hidden="true">
                            <svg class="cnm-dm-hud-ring-svg" viewBox="0 0 54 54">
                                <circle class="cnm-dm-hud-ring-track" cx="27" cy="27" r="22" />
                                <circle class="cnm-dm-hud-ring-fill" id="cnmDmHudRingCircle" cx="27" cy="27" r="22"
                                        stroke-dasharray="138.23" stroke-dashoffset="<?php echo esc_attr((string) $hudOffset); ?>" />
                            </svg>
                            <span class="cnm-dm-hud-ring-pct" id="cnmDmHudRingPct"><?php echo esc_html((string) round($completionPct)); ?>%</span>
                        </div>
                        <div class="cnm-dm-hud-meta">
                            <div class="cnm-dm-hud-eyebrow">Daily Execution HUD</div>
                            <div class="cnm-dm-hud-title" id="cnmDmHudTitle"><?php echo esc_html((string) ($compSum['label'] ?? '0 / 0')); ?> missions finished</div>
                            <div class="cnm-dm-hud-sub" id="cnmDmHudRemainingMins">Estimating remaining mission time&hellip;</div>
                        </div>
                    </div>
                    <div class="cnm-dm-hud-actions">
                        <button type="button" class="cnm-dm-domino-btn" id="cnmDmDominoToggle" aria-pressed="false">
                            &#127919; One Task at a Time
                        </button>
                    </div>
                </section>

                <!-- 4-Metric Summary Strip (Allocated, Recorded Study Time, Completed Count, Availability strictly separated) -->
                <section class="cnm-dm-summary-grid" id="cnmDmSummaryStrip" aria-label="Selected day summary">
                    <div class="cnm-dm-summary-card" id="cnmDmAllocatedCard">
                        <div class="cnm-dm-summary-label">Allocated time</div>
                        <div class="cnm-dm-summary-value" id="cnmDmAllocatedValue"><?php echo esc_html((string) ($allocSum['formatted'] ?? '0m')); ?></div>
                        <div class="cnm-dm-summary-sub" id="cnmDmAllocatedDetail"><?php echo esc_html((string) ($allocSum['detail_label'] ?? '')); ?></div>
                    </div>

                    <div class="cnm-dm-summary-card" id="cnmDmRecordedCard">
                        <div class="cnm-dm-summary-label">Recorded study time</div>
                        <?php $recStatus = (string) ($recSum['status'] ?? 'ok'); ?>
                        <div class="cnm-dm-summary-value <?php echo $recStatus === 'unavailable' ? 'cnm-dm-summary-value--muted' : 'cnm-dm-summary-value--emerald'; ?>"
                             id="cnmDmRecordedValue"
                             data-recorded-status="<?php echo esc_attr($recStatus); ?>"><?php echo esc_html((string) ($recSum['formatted'] ?? ($recStatus === 'unavailable' ? 'Unavailable' : '0m'))); ?></div>
                        <div class="cnm-dm-summary-sub" id="cnmDmRecordedDetail"><?php echo esc_html((string) ($recSum['detail_label'] ?? 'From actual recorded Focus Blocks only')); ?></div>
                        <?php if (!empty($recSum['manual_detail_label'])): ?>
                            <div class="cnm-dm-summary-manual" id="cnmDmManualTimeDetail"><?php echo esc_html((string) $recSum['manual_detail_label']); ?></div>
                        <?php else: ?>
                            <div class="cnm-dm-summary-manual" id="cnmDmManualTimeDetail" hidden></div>
                        <?php endif; ?>
                    </div>

                    <div class="cnm-dm-summary-card" id="cnmDmCompletedSummaryCard">
                        <div class="cnm-dm-summary-row-top">
                            <span class="cnm-dm-summary-label">Completed missions</span>
                            <span class="cnm-dm-summary-pct" id="cnmDmCompletionPctLabel"><?php echo esc_html(rtrim(rtrim(number_format($completionPct, 1, '.', ''), '0'), '.') . '%'); ?></span>
                        </div>
                        <div class="cnm-dm-summary-value" id="cnmDmCompletedValue"><?php echo esc_html((string) ($compSum['label'] ?? '0 / 0')); ?></div>
                        <div class="cnm-dm-progress-track"
                             role="progressbar"
                             id="cnmDmCompletionProgressbar"
                             aria-label="Scheduled mission completion progress"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             aria-valuenow="<?php echo esc_attr((string) $completionPct); ?>">
                            <div class="cnm-dm-progress-fill" id="cnmDmCompletionBarFill" style="width: <?php echo esc_attr((string) $completionPct); ?>%;"></div>
                        </div>
                        <div class="cnm-dm-summary-sub" id="cnmDmCompletedDetail"><?php echo esc_html((string) ($compSum['detail_label'] ?? '')); ?></div>
                    </div>

                    <div class="cnm-dm-summary-card" id="cnmDmAvailabilityCard">
                        <div class="cnm-dm-summary-row-top">
                            <span class="cnm-dm-summary-label">Daily availability</span>
                            <?php if ($canEdit): ?>
                                <button type="button" class="cnm-dm-inline-action" id="cnmDmAvailabilityBtn">
                                    <?php echo esc_html((string) ($availSum['setup_action_label'] ?? 'Set availability')); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="cnm-dm-summary-value<?php echo empty($availSum['is_set']) ? ' cnm-dm-summary-value--muted' : (!empty($availSum['is_over_capacity']) ? ' cnm-dm-summary-value--attention' : ''); ?>" id="cnmDmAvailabilityValue">
                            <?php if (!empty($availSum['is_set']) && $availSum['day_available_hours'] !== null): ?>
                                <?php echo esc_html(rtrim(rtrim(number_format((float) $availSum['day_available_hours'], 1, '.', ''), '0'), '.') . 'h budget'); ?>
                            <?php else: ?>
                                Availability not set
                            <?php endif; ?>
                        </div>
                        <div class="cnm-dm-summary-sub" id="cnmDmAvailabilityDetail">
                            <?php echo esc_html(!empty($availSum['is_set']) ? (string) ($availSum['label'] ?? '') : 'Set your study budget to compare planned missions against capacity.'); ?>
                        </div>
                    </div>
                </section>

                <!-- Dynamic Execution Workspace Root (Hydrated & updated live by refocus-daily-missions.js) -->
                <div id="cnmDmWorkspaceBody" class="cnm-dm-workspace-body">
                    <!-- Overdue / Earlier Unfinished Work Section (Collapsed behind count by default) -->
                    <section class="cnm-dm-section cnm-dm-section--overdue" id="cnmDmOverdueSection" aria-labelledby="cnmDmOverdueHeading" hidden>
                        <details class="cnm-dm-overdue-details" id="cnmDmOverdueDetails">
                            <summary class="cnm-dm-overdue-summary" id="cnmDmOverdueSummaryToggle">
                                <span class="cnm-dm-overdue-summary-main">
                                    <span class="cnm-dm-overdue-count-badge" id="cnmDmOverdueCountBadge">0</span>
                                    <span class="cnm-dm-overdue-title-wrap">
                                        <span class="cnm-dm-eyebrow cnm-dm-eyebrow--attention">EARLIER UNFINISHED WORK</span>
                                        <span class="cnm-dm-overdue-heading-text" id="cnmDmOverdueHeading">Earlier unfinished work (0)</span>
                                    </span>
                                </span>
                                <span class="cnm-dm-overdue-summary-hint" id="cnmDmOverdueSummaryHint">Review &#9662;</span>
                            </summary>
                            <div class="cnm-dm-overdue-body">
                                <p class="cnm-dm-section-sub">Kept on their original scheduled dates—never moved into today automatically. Choose what fits today, pick another day, or leave unscheduled.</p>
                                <p class="cnm-calm-backlog-note" id="cnmMissionsCalmBacklogNote">Earlier unfinished tasks stay here calmly &mdash; move just 1 into today or leave the rest for later.</p>
                                <div class="cnm-dm-card-stack" id="cnmDmOverdueList"></div>
                            </div>
                        </details>
                    </section>

                    <!-- Empty / Incomplete Setup / All-Completed State Card -->
                    <section class="cnm-dm-state-card" id="cnmDmScreenStateCard" aria-labelledby="cnmDmScreenStateHeading" hidden></section>

                    <!-- Next Mission Spotlight -->
                    <section class="cnm-dm-section" id="cnmDmNextMissionSection" aria-labelledby="cnmDmNextMissionHeading" hidden>
                        <div class="cnm-dm-section-header">
                            <div>
                                <div class="cnm-dm-eyebrow cnm-dm-eyebrow--gold">UP NEXT</div>
                                <h2 class="cnm-dm-section-title" id="cnmDmNextMissionHeading">Next mission</h2>
                            </div>
                        </div>
                        <div id="cnmDmNextMissionContainer"></div>
                    </section>

                    <!-- Remaining Scheduled Missions -->
                    <section class="cnm-dm-section" id="cnmDmRemainingSection" aria-labelledby="cnmDmRemainingHeading" hidden>
                        <div class="cnm-dm-section-header">
                            <div>
                                <div class="cnm-dm-eyebrow">SCHEDULED FOR THIS DAY</div>
                                <h2 class="cnm-dm-section-title" id="cnmDmRemainingHeading">Remaining missions</h2>
                            </div>
                        </div>
                        <ol class="cnm-dm-mission-list" id="cnmDmRemainingList"></ol>
                    </section>

                    <div id="cnmDmExistingWorkAnchor"></div>

                    <!-- Separate Unscheduled Work Section -->
                    <section class="cnm-dm-section cnm-dm-section--unscheduled" id="cnmDmUnscheduledSection" aria-labelledby="cnmDmUnscheduledHeading" hidden>
                        <div class="cnm-dm-section-header">
                            <div>
                                <div class="cnm-dm-eyebrow">UNSCHEDULED POOL</div>
                                <h2 class="cnm-dm-section-title" id="cnmDmUnscheduledHeading">Unscheduled work</h2>
                                <p class="cnm-dm-section-sub">Separate from your daily schedule and excluded from today's allocated time—schedule items only when you have room.</p>
                            </div>
                        </div>
                        <div class="cnm-dm-card-stack" id="cnmDmUnscheduledList"></div>
                    </section>

                    <!-- Collapsible Completed Work & Day Outcome Receipts -->
                    <section class="cnm-dm-section" id="cnmDmCompletedSection" aria-label="Completed work" hidden>
                        <details class="cnm-dm-completed-details" id="cnmDmCompletedDetails" open>
                            <summary class="cnm-dm-completed-summary" id="cnmDmCompletedSummaryToggle">
                                <span class="cnm-dm-completed-summary-title" id="cnmDmCompletedHeading">Completed work (0)</span>
                                <span class="cnm-dm-completed-chevron" aria-hidden="true">Toggle &#9662;</span>
                            </summary>
                            <div class="cnm-dm-completed-body">
                                <div class="cnm-dm-card-stack" id="cnmDmCompletedList"></div>
                                <div class="cnm-dm-card-stack" id="cnmDmReceiptsList"></div>
                            </div>
                        </details>
                    </section>
                </div>

                <?php require __DIR__ . '/partials/daily-missions-modals.php'; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmDmInitialEnvelope" type="application/json"><?php echo wp_json_encode($missions_envelope, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/refocus-daily-missions.js', 'cnm-refocus-daily-missions', [], true); ?>
<?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
</body>
</html>
