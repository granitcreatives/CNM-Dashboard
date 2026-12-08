<?php
/**
 * Template: REFOCUS Weekly Power Planner v1
 *
 * Route: /dashboard/refocus/weekly-planner (alias: /dashboard#refocus-weekly-planner)
 * Canonical Store: wp_cnm_universal_tool_states (tool_type = 'power_planner', tool_key = 'default')
 *
 * Variables injected by RefocusWeeklyPlannerController:
 * @var array<string, mixed> $planner_envelope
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
$wpCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-weekly-planner.css';
$wpCssVer = is_file($wpCssDiskPath) ? (string) filemtime($wpCssDiskPath) : '1.0.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$wpJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-weekly-planner.js';
$wpJsVer = is_file($wpJsDiskPath) ? (string) filemtime($wpJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$wpCssUrl = add_query_arg('ver', $wpCssVer, plugins_url('assets/css/refocus-weekly-planner.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$wpJsUrl = add_query_arg('ver', $wpJsVer, plugins_url('assets/js/refocus-weekly-planner.js', $pluginMainFile));

$status = (string) ($planner_envelope['status'] ?? 'ok');
$canEdit = !empty($planner_envelope['can_edit']);
$student = is_array($planner_envelope['student'] ?? null) ? $planner_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);
$targetExam = strtoupper((string) ($student['target_exam'] ?? ''));
$isNeet = (strpos($targetExam, 'NEET') !== false);

$navigation = is_array($planner_envelope['navigation'] ?? null) ? $planner_envelope['navigation'] : [];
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

$vm = is_array($planner_envelope['planner_view'] ?? null) ? $planner_envelope['planner_view'] : [];
$weekInfo = is_array($vm['week'] ?? null) ? $vm['week'] : [];
$calGrid = is_array($vm['calendar_grid'] ?? null) ? $vm['calendar_grid'] : [];
$capacity = is_array($vm['capacity'] ?? null) ? $vm['capacity'] : [];
$availCap = is_array($capacity['available_study_time'] ?? null) ? $capacity['available_study_time'] : [];
$allocCap = is_array($capacity['time_allocated'] ?? null) ? $capacity['time_allocated'] : [];
$bufferCap = is_array($capacity['buffer'] ?? null) ? $capacity['buffer'] : [];
$unallocCap = is_array($capacity['unallocated_time'] ?? null) ? $capacity['unallocated_time'] : [];
$completedCap = is_array($capacity['reported_completed'] ?? null) ? $capacity['reported_completed'] : [];
$recordedCap = is_array($capacity['recorded_study_time'] ?? null) ? $capacity['recorded_study_time'] : [];
$unschedCap = is_array($capacity['unscheduled_work'] ?? null) ? $capacity['unscheduled_work'] : [];
$conflictsCap = is_array($capacity['conflicts'] ?? null) ? $capacity['conflicts'] : [];

$weekDays = is_array($vm['week_days'] ?? null) ? $vm['week_days'] : [];
$unscheduledTasks = is_array($vm['unscheduled_tasks'] ?? null) ? $vm['unscheduled_tasks'] : [];
$unfinishedTasks = is_array($vm['unfinished_earlier_tasks'] ?? null) ? $vm['unfinished_earlier_tasks'] : [];
$bpContext = is_array($vm['blueprint_context'] ?? null) ? $vm['blueprint_context'] : [];
$suggestions = is_array($vm['suggestions'] ?? null) ? $vm['suggestions'] : [];

$selectedDate = (string) ($weekInfo['selected_date'] ?? '');
$selectedDayModel = $weekDays[0] ?? null;
foreach ($weekDays as $wdItem) {
    if (($wdItem['date'] ?? '') === $selectedDate) {
        $selectedDayModel = $wdItem;
        break;
    }
}

$hasAnyFlexibleInWeek = false;
foreach ($weekDays as $wdCheck) {
    if (!empty($wdCheck['flexible_blocks'])) {
        $hasAnyFlexibleInWeek = true;
        break;
    }
}

$barFillPct = isset($allocCap['bar_fill_pct']) && is_numeric($allocCap['bar_fill_pct'])
    ? round((float) $allocCap['bar_fill_pct'], 2)
    : 0.0;
$barRatioPct = isset($allocCap['ratio_pct']) && is_numeric($allocCap['ratio_pct'])
    ? round((float) $allocCap['ratio_pct'], 2)
    : null;
$bufferFillPct = isset($bufferCap['ratio_pct']) && is_numeric($bufferCap['ratio_pct'])
    ? round((float) $bufferCap['ratio_pct'], 2)
    : 0.0;
$isOverallocated = !empty($unallocCap['is_overallocated']);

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
    <title>REFOCUS · Weekly Power Planner — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-weekly-planner.css', 'cnm-refocus-weekly-planner'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmWpMainContent">Skip to Weekly Power Planner</a>

<div class="cnm-rh-shell"
     id="cnmWpShell"
     data-planner-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'weekly_planner';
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

        <main class="cnm-wp-main" id="cnmWpMainContent">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-wp-state-card" id="cnmWpRestrictedCard" aria-labelledby="cnmWpRestrictedHeading">
                    <h1 id="cnmWpRestrictedHeading" style="margin:0 0 10px; font-size:24px;">REFOCUS Entitlement Required</h1>
                    <p style="margin:0 0 18px; color:var(--rh-muted);">
                        <?php echo esc_html((string) ($planner_envelope['error_message'] ?? 'Weekly Power Planner requires an active REFOCUS program entitlement.')); ?>
                    </p>
                    <a class="cnm-wp-btn cnm-wp-btn--gold" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                        Return to My workspace
                    </a>
                
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                    <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                        <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                </div>
</section>

            <?php elseif ($status === 'unavailable' || empty($vm)): ?>
                <section class="cnm-wp-state-card" id="cnmWpUnavailableCard" aria-labelledby="cnmWpUnavailableHeading">
                    <h1 id="cnmWpUnavailableHeading" style="margin:0 0 10px; font-size:24px;">Weekly Power Planner Temporarily Unavailable</h1>
                    <p style="margin:0 0 18px; color:var(--rh-muted);">
                        <?php echo esc_html((string) ($planner_envelope['error_message'] ?? 'Your Weekly Power Planner could not be loaded right now. Your saved schedule is untouched.')); ?>
                    </p>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="cnm-wp-btn cnm-wp-btn--gold" href="<?php echo esc_url(add_query_arg([], $_SERVER['REQUEST_URI'] ?? site_url('/dashboard/refocus/weekly-planner'))); ?>">
                            Retry loading planner
                        </a>
                        <a class="cnm-wp-btn" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to workspace
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <!-- 1. Page Header & Week Navigation Controls -->
                <header class="cnm-wp-header">
                    <div class="cnm-wp-header__titles">
                        <h1>Weekly Power Planner</h1>
                        <p class="cnm-wp-header__subtitle">
                            Plan a realistic week. Make room to follow through.
                            <?php if ($isParentView): ?>
                                &middot; Viewing <strong><?php echo esc_html($studentName); ?></strong>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="cnm-wp-header__controls">
                        <div class="cnm-wp-header__bar">
                            <div class="cnm-wp-week-switcher" role="group" aria-label="Week navigation">
                                <button type="button"
                                        class="cnm-wp-week-nav-btn"
                                        id="cnmWpPrevWeekBtn"
                                        data-target-week="<?php echo esc_attr((string) ($weekInfo['prev_week_key'] ?? '')); ?>"
                                        aria-label="Previous week">
                                    &lsaquo;
                                </button>
                                <span class="cnm-wp-week-range-label" id="cnmWpWeekRangeLabel">
                                    <?php echo esc_html((string) ($weekInfo['range_label'] ?? '')); ?>
                                </span>
                                <button type="button"
                                        class="cnm-wp-week-nav-btn"
                                        id="cnmWpNextWeekBtn"
                                        data-target-week="<?php echo esc_attr((string) ($weekInfo['next_week_key'] ?? '')); ?>"
                                        aria-label="Next week">
                                    &rsaquo;
                                </button>
                            </div>

                            <button type="button"
                                    class="cnm-wp-btn"
                                    id="cnmWpThisWeekBtn"
                                    data-this-week="<?php echo esc_attr((string) ($weekInfo['this_week_key'] ?? '')); ?>">
                                This week
                            </button>

                            <button type="button"
                                    class="cnm-wp-btn cnm-wp-hide-mobile"
                                    id="cnmWpSuggestedJumpBtn">
                                Suggested work (<span id="cnmWpSuggestionsCountBadge"><?php echo count($suggestions); ?></span>)
                            </button>

                            <?php if ($canEdit): ?>
                                <button type="button"
                                        class="cnm-wp-btn cnm-wp-btn--gold cnm-wp-hide-mobile"
                                        id="cnmWpAddTaskBtn">
                                    + Add study block
                                </button>
                            <?php else: ?>
                                <span class="cnm-wp-readonly-pill" id="cnmWpParentReadonlyBadge">
                                    Parent read-only view
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="cnm-wp-header__subrow">
                            <span class="cnm-wp-status-pill" id="cnmWpSaveStatusPill" role="status" aria-live="polite">
                                <span id="cnmWpSaveStatusText">Schedule synced &middot; <?php echo esc_html((string) ($vm['clock']['timezone'] ?? 'Asia/Kolkata')); ?></span>
                            </span>
                            <?php if ($canEdit): ?>
                                <button type="button"
                                        class="cnm-wp-btn cnm-wp-btn--link cnm-wp-hide-mobile"
                                        id="cnmWpEditAvailabilityBtn">
                                    Availability &amp; commitments
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </header>

                <!-- Subject Balance Strip (Physics / Chemistry / Biology or Mathematics) -->
                <?php
                $wpThirdSubj = (strtoupper((string) ($student['target_exam'] ?? 'JEE')) === 'NEET') ? 'Biology' : 'Mathematics';
                ?>
                <div class="cnm-subject-balance-strip" id="cnmPlannerBalanceStrip" role="region" aria-label="Weekly subject balance">
                    <span style="font-size: 12px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #9FB0C7;">Subject Balance:</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="physics" id="cnmWpBalPhysics">Physics</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="chemistry" id="cnmWpBalChemistry">Chemistry</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="<?php echo esc_attr(strtolower($wpThirdSubj)); ?>" id="cnmWpBalThird"><?php echo esc_html($wpThirdSubj); ?></span>
                </div>
                <script>
                (function() {
                    'use strict';
                    var strip = document.getElementById('cnmPlannerBalanceStrip');
                    var mainEl = document.getElementById('cnmWpMainContent');
                    if (!strip || !mainEl) return;
                    function syncBalancePills() {
                        var text = (mainEl.textContent || '').toLowerCase();
                        var cards = Array.prototype.slice.call(mainEl.querySelectorAll('.cnm-wp-task, .cnm-wp-card, [data-task-id]'));
                        var cardText = cards.map(function(c) { return (c.textContent || '').toLowerCase(); }).join(' ');
                        var source = cards.length > 0 ? cardText : text;
                        strip.querySelectorAll('.cnm-subject-balance-pill').forEach(function(pill) {
                            var key = (pill.getAttribute('data-balance-subject') || '').toLowerCase();
                            var matched = key && (source.indexOf(key) !== -1 || (key === 'mathematics' && source.indexOf('math') !== -1) || (key === 'biology' && source.indexOf('bio') !== -1));
                            pill.classList.toggle('is-scheduled', !!matched);
                        });
                    }
                    if (typeof MutationObserver === 'function') {
                        new MutationObserver(syncBalancePills).observe(mainEl, { childList: true, subtree: true });
                    }
                    setTimeout(syncBalancePills, 300);
                })();
                </script>

                <!-- 2. Alerts: Failed-Save Recovery, Failed-Drag Move Recovery, Concurrent 409 Conflict & Undo Toast -->
                <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpRecoveryBanner" role="alert" hidden>
                    <div>
                        <strong id="cnmWpRecoveryTitle">Changes could not be saved</strong>
                        <div id="cnmWpRecoveryDetail" style="font-size:13.5px; margin-top:2px;">Your unsaved edits are preserved locally.</div>
                    </div>
                    <div class="cnm-wp-banner__actions">
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpRecoveryRetryBtn">Retry save</button>
                        <button type="button" class="cnm-wp-btn" id="cnmWpRecoveryReopenBtn">Review draft</button>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpRecoveryDiscardBtn">Discard draft</button>
                    </div>
                </div>

                <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpUnsavedMoveBanner" role="alert" hidden>
                    <div>
                        <strong>Move not saved &mdash; confirmed position restored</strong>
                        <div id="cnmWpUnsavedMoveDetail" style="font-size:13.5px; margin-top:2px;"></div>
                    </div>
                    <div class="cnm-wp-banner__actions">
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpRetryMoveBtn">Retry move</button>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDiscardMoveBtn">Dismiss</button>
                    </div>
                </div>

                <div class="cnm-wp-banner cnm-wp-banner--conflict" id="cnmWpConflictBanner" role="alert" hidden>
                    <div>
                        <strong>Schedule updated in another session</strong>
                        <div id="cnmWpConflictDetail" style="font-size:13.5px; margin-top:2px;">
                            We loaded the latest confirmed schedule without overwriting the other session. Your draft edits are still preserved.
                        </div>
                    </div>
                    <div class="cnm-wp-banner__actions">
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpConflictApplyBtn">Apply my draft on latest schedule</button>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpConflictDismissBtn">Dismiss</button>
                    </div>
                </div>

                <div class="cnm-wp-banner cnm-wp-banner--undo" id="cnmWpUndoToast" role="status" aria-live="polite" hidden>
                    <div id="cnmWpUndoText">Study block removed from schedule.</div>
                    <div class="cnm-wp-banner__actions">
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpUndoBtn">Undo</button>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpUndoCloseBtn" aria-label="Dismiss undo notice">&#10005;</button>
                    </div>
                </div>

                <!-- 3. Honest Time & Capacity Card (6 Strictly Separate Measures + "Time allocated" Bar) -->
                <section class="cnm-wp-capacity-card" id="cnmWpCapacitySection" aria-label="Weekly time and capacity summary">
                    <div class="cnm-wp-capacity-grid" id="cnmWpCapacityMetrics">
                        <!-- 1) Available study time -->
                        <div class="cnm-wp-cap-metric" data-measure="available_study_time">
                            <div class="cnm-wp-cap-metric__head">
                                <span class="cnm-wp-cap-metric__val" id="cnmWpCapAvailVal"><?php echo esc_html((string) ($availCap['label'] ?? 'Not set')); ?></span>
                                <span class="cnm-wp-cap-metric__name">Available study time</span>
                            </div>
                            <div class="cnm-wp-cap-metric__sub" id="cnmWpCapAvailSub">
                                <?php echo esc_html((string) ($availCap['sublabel'] ?? 'Your chosen weekly self-study budget')); ?>
                            </div>
                        </div>

                        <!-- 2) Time allocated -->
                        <div class="cnm-wp-cap-metric" data-measure="time_allocated">
                            <div class="cnm-wp-cap-metric__head">
                                <span class="cnm-wp-cap-metric__val" id="cnmWpCapAllocVal"><?php echo esc_html((string) ($allocCap['label'] ?? '0h')); ?></span>
                                <span class="cnm-wp-cap-metric__name">Time allocated</span>
                            </div>
                            <div class="cnm-wp-cap-metric__sub" id="cnmWpCapAllocSub">
                                Across <?php echo (int) ($allocCap['scheduled_blocks_count'] ?? 0); ?> scheduled <?php echo ((int) ($allocCap['scheduled_blocks_count'] ?? 0) === 1) ? 'block' : 'blocks'; ?>.
                                <?php if (!empty($allocCap['untimed_note'])): ?>
                                    <span style="color:var(--rh-attention-text); font-weight:600;"><?php echo esc_html((string) $allocCap['untimed_note']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 3) Unallocated time & 4) Buffer -->
                        <div class="cnm-wp-cap-metric" data-measure="unallocated_and_buffer">
                            <div class="cnm-wp-cap-metric__head">
                                <?php if ($isOverallocated): ?>
                                    <span class="cnm-wp-cap-metric__val cnm-wp-cap-metric__val--overload" id="cnmWpCapUnallocVal">
                                        +<?php echo esc_html((string) ($unallocCap['overallocated_label'] ?? '0h')); ?>
                                    </span>
                                    <span class="cnm-wp-cap-metric__name" id="cnmWpCapUnallocName" style="color:var(--rh-danger-text);">Over study budget</span>
                                <?php else: ?>
                                    <span class="cnm-wp-cap-metric__val" id="cnmWpCapUnallocVal"><?php echo esc_html((string) ($unallocCap['label'] ?? '—')); ?></span>
                                    <span class="cnm-wp-cap-metric__name" id="cnmWpCapUnallocName">Unallocated time</span>
                                <?php endif; ?>
                            </div>
                            <div class="cnm-wp-cap-buffer-row">
                                <span class="cnm-wp-cap-metric__sub">
                                    Buffer reserved: <strong id="cnmWpCapBufferVal" style="color:var(--rh-text);"><?php echo esc_html((string) ($bufferCap['label'] ?? '0h')); ?></strong>
                                </span>
                                <?php if ($canEdit): ?>
                                    <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpReserveBufferBtn" style="padding:4px 10px; font-size:12.5px;">
                                        Reserve buffer
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 5) Reported completed (separate from time allocation) -->
                        <div class="cnm-wp-cap-metric" data-measure="reported_completed">
                            <div class="cnm-wp-cap-metric__head">
                                <span class="cnm-wp-cap-metric__val" id="cnmWpCapCompletedVal"><?php echo esc_html((string) ($completedCap['label'] ?? '0 of 0 blocks')); ?></span>
                                <span class="cnm-wp-cap-metric__name">Reported completed</span>
                            </div>
                            <div class="cnm-wp-cap-metric__sub">
                                <?php echo esc_html((string) ($completedCap['sublabel'] ?? 'Completion is separate from allocated time.')); ?>
                            </div>
                        </div>

                        <!-- 6) Recorded study time (actual Focus Block sessions, separate from planned & reported) -->
                        <div class="cnm-wp-cap-metric" data-measure="recorded_study_time">
                            <div class="cnm-wp-cap-metric__head">
                                <span class="cnm-wp-cap-metric__val" id="cnmWpCapRecordedVal" style="font-size:17px;">
                                    <?php echo esc_html((string) ($recordedCap['label'] ?? '0m recorded')); ?>
                                </span>
                                <span class="cnm-wp-cap-metric__name">Recorded study time</span>
                            </div>
                            <div class="cnm-wp-cap-metric__sub">
                                Actual Focus Block sessions, separate from planned allocation.
                            </div>
                        </div>
                    </div>

                    <!-- Allocation Bar Labeled "Time allocated" Matching Exact Ratio -->
                    <div class="cnm-wp-alloc-bar-wrap">
                        <div class="cnm-wp-alloc-bar__header">
                            <span class="cnm-wp-alloc-bar__label" id="cnmWpAllocationBarLabel">Time allocated</span>
                            <span class="cnm-wp-alloc-bar__meta" id="cnmWpAllocationBarMeta">
                                <?php if (!empty($availCap['is_set']) && $barRatioPct !== null): ?>
                                    <?php echo esc_html((string) $allocCap['label']); ?> of <?php echo esc_html((string) $availCap['label']); ?> study budget (<?php echo esc_html((string) $barRatioPct); ?>%)
                                    <?php if ((int) ($bufferCap['minutes'] ?? 0) > 0): ?>
                                        &middot; +<?php echo esc_html((string) $bufferCap['label']); ?> buffer reserved
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php echo esc_html((string) ($allocCap['label'] ?? '0h')); ?> scheduled &middot; Set weekly study budget to track allocation ratio
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="cnm-wp-alloc-bar__track"
                             role="progressbar"
                             aria-labelledby="cnmWpAllocationBarLabel"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             aria-valuenow="<?php echo esc_attr((string) $barFillPct); ?>">
                            <div class="cnm-wp-alloc-bar__fill<?php echo $isOverallocated ? ' is-overallocated' : ''; ?>"
                                 id="cnmWpAllocationBarFill"
                                 data-fill-pct="<?php echo esc_attr((string) $barFillPct); ?>"
                                 data-ratio-pct="<?php echo esc_attr($barRatioPct !== null ? (string) $barRatioPct : ''); ?>"
                                 style="width: <?php echo esc_attr((string) $barFillPct); ?>%;"></div>
                            <div class="cnm-wp-alloc-bar__buffer"
                                 id="cnmWpAllocationBarBuffer"
                                 style="width: <?php echo esc_attr((string) $bufferFillPct); ?>%;"></div>
                        </div>
                    </div>

                    <div class="cnm-wp-capacity-footnotes">
                        <span id="cnmWpOpenWindowStatement">
                            <?php echo esc_html((string) ($availCap['open_window_statement'] ?? 'Open windows show when you can study—not hours you must fill.')); ?>
                        </span>
                        <span id="cnmWpCommitmentStatement">
                            <?php echo esc_html((string) ($availCap['fixed_commitment_statement'] ?? '')); ?>
                        </span>
                    </div>
                </section>

                <!-- Subject Distribution & Burnout Guard Strip -->
                <section class="cnm-wp-balance-strip" id="cnmWpBalanceStrip" aria-label="Subject distribution and burnout guard">
                    <div class="cnm-wp-balance-head">
                        <div class="cnm-wp-balance-title-wrap">
                            <span class="cnm-wp-balance-eyebrow">Subject Mix &amp; Burnout Guard</span>
                            <span class="cnm-wp-balance-summary" id="cnmWpBalanceSummary">Analyzing scheduled week blocks&hellip;</span>
                        </div>
                        <span class="cnm-wp-burnout-badge" id="cnmWpBurnoutBadge" data-zone="flow">&#128994; Sustainable Flow</span>
                    </div>
                    <div class="cnm-wp-mix-bar" id="cnmWpMixBar" role="img" aria-label="Subject mix percentages">
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--physics" id="cnmWpMixPhys" style="width: 0%;"></div>
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--chemistry" id="cnmWpMixChem" style="width: 0%;"></div>
                        <div class="cnm-wp-mix-seg <?php echo $isNeet ? 'cnm-wp-mix-seg--biology' : 'cnm-wp-mix-seg--maths'; ?>" id="cnmWpMixMaths" style="width: 0%;"></div>
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--revision" id="cnmWpMixRev" style="width: 0%;"></div>
                    </div>
                    <div class="cnm-wp-mix-legend" id="cnmWpMixLegend"></div>
                </section>

                <!-- 4. Unfinished Work from Earlier Days (No Automatic Rollover — Deliberate Rescheduling Only) -->
                <section class="cnm-wp-banner cnm-wp-banner--unfinished"
                         id="cnmWpUnfinishedSection"
                         aria-label="Unfinished work from earlier days"
                         <?php echo empty($unfinishedTasks) ? 'hidden' : ''; ?>>
                    <div style="display:flex; justify-content:space-between; align-items:baseline; gap:10px; flex-wrap:wrap;">
                        <div>
                            <strong style="color:var(--rh-gold);">Unfinished work from earlier days (<span id="cnmWpUnfinishedCount"><?php echo count($unfinishedTasks); ?></span>)</strong>
                            <span style="font-size:13px; color:var(--rh-muted); margin-left:6px;">
                                Kept on its original date without automatic rollover. Reschedule deliberately when ready.
                            </span>
                        </div>
                    </div>
                    <div class="cnm-wp-unfinished-list" id="cnmWpUnfinishedList">
                        <?php foreach ($unfinishedTasks as $ufTask): ?>
                            <div class="cnm-wp-unfinished-item" data-unfinished-task-id="<?php echo esc_attr((string) $ufTask['id']); ?>">
                                <div>
                                    <strong><?php echo esc_html((string) $ufTask['title']); ?></strong>
                                    <span style="font-size:12.5px; color:var(--rh-muted); margin-left:6px;">
                                        <?php echo esc_html((string) $ufTask['subject']); ?> &middot; Originally <?php echo esc_html((string) $ufTask['scheduled_date']); ?> &middot; <?php echo esc_html((string) $ufTask['duration_formatted']); ?>
                                    </span>
                                </div>
                                <div class="cnm-wp-banner__actions">
                                    <button type="button" class="cnm-wp-btn" data-wp-open-task="<?php echo esc_attr((string) $ufTask['id']); ?>">Open task</button>
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" data-wp-move-task="<?php echo esc_attr((string) $ufTask['id']); ?>">Reschedule</button>
                                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-unschedule-task="<?php echo esc_attr((string) $ufTask['id']); ?>">Return to unscheduled</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- 5. DESKTOP WORKSPACE: 7-Day Calendar / List + Bottom Unscheduled Tray + Right Context Rail -->
                <div class="cnm-wp-desktop-workspace" id="cnmWpDesktopWorkspace">
                    <div class="cnm-wp-board-col">
                        <div class="cnm-wp-board-toolbar">
                            <div class="cnm-wp-view-tabs" role="tablist" aria-label="Calendar display mode">
                                <button type="button" class="cnm-wp-view-tab is-active" id="cnmWpTabWeekBtn" role="tab" aria-selected="true" data-wp-view-mode="week">
                                    Week
                                </button>
                                <button type="button" class="cnm-wp-view-tab" id="cnmWpTabListBtn" role="tab" aria-selected="false" data-wp-view-mode="list">
                                    List
                                </button>
                            </div>

                            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <?php if (((int) ($conflictsCap['overlap_count'] ?? 0) + (int) ($conflictsCap['window_count'] ?? 0)) > 0): ?>
                                    <span class="cnm-wp-conflict-tag" id="cnmWpConflictSummaryBadge" style="padding:5px 10px; font-size:12px;">
                                        <?php echo (int) ($conflictsCap['overlap_count'] ?? 0); ?> overlap &middot; <?php echo (int) ($conflictsCap['window_count'] ?? 0); ?> outside-window
                                    </span>
                                <?php else: ?>
                                    <span class="cnm-wp-conflict-tag" id="cnmWpConflictSummaryBadge" style="padding:5px 10px; font-size:12px;" hidden></span>
                                <?php endif; ?>

                                <button type="button"
                                        class="cnm-wp-btn cnm-wp-btn--subtle"
                                        id="cnmWpToggleFullDayBtn"
                                        aria-pressed="<?php echo !empty($calGrid['is_full_day_range']) ? 'true' : 'false'; ?>">
                                    <?php echo !empty($calGrid['is_full_day_range']) ? 'Compact hours' : 'Full day (06:00–23:00)'; ?>
                                </button>

                                <a class="cnm-wp-btn cnm-wp-btn--subtle"
                                   id="cnmWpOpenDailyMissionsLink"
                                   href="<?php echo esc_url((string) ($vm['links']['daily_missions_url'] ?? site_url('/dashboard#daily-missions'))); ?>"
                                   <?php echo $isParentView ? 'hidden' : ''; ?>>
                                    Daily Missions &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- 5A. Desktop 7-Day Timed Calendar Card -->
                        <div class="cnm-wp-calendar-card" id="cnmWpWeekCalendarCard">
                            <!-- 7-Day Column Headers -->
                            <div class="cnm-wp-cal-header" id="cnmWpCalHeader">
                                <div class="cnm-wp-cal-corner">Time</div>
                                <?php foreach ($weekDays as $wDay): ?>
                                    <div class="cnm-wp-cal-day-head<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?><?php echo !empty($wDay['is_selected']) ? ' is-selected' : ''; ?>"
                                         data-day-header="<?php echo esc_attr((string) $wDay['date']); ?>">
                                        <div class="cnm-wp-cal-day-head__top">
                                            <button type="button"
                                                    class="cnm-wp-cal-day-select-btn"
                                                    data-wp-select-day="<?php echo esc_attr((string) $wDay['date']); ?>"
                                                    aria-label="Select <?php echo esc_attr((string) $wDay['full_day_label']); ?>">
                                                <span class="cnm-wp-cal-day-name"><?php echo esc_html((string) $wDay['day_short']); ?></span>
                                                <span class="cnm-wp-cal-day-date"><?php echo esc_html((string) $wDay['header_date_label']); ?></span>
                                            </button>
                                            <?php if ($canEdit): ?>
                                                <button type="button"
                                                        class="cnm-wp-cal-day-add-btn"
                                                        data-wp-add-on-day="<?php echo esc_attr((string) $wDay['date']); ?>"
                                                        data-suggested-start="<?php echo esc_attr((string) ($wDay['suggested_start_time'] ?? '16:00')); ?>"
                                                        aria-label="Add study block on <?php echo esc_attr((string) $wDay['full_day_label']); ?>">
                                                    +
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        <div class="cnm-wp-cal-day-alloc<?php echo !empty($wDay['has_daily_overload']) ? ' is-overloaded' : ''; ?>">
                                            <?php echo esc_html((string) $wDay['allocated_label']); ?> allocated<?php echo !empty($wDay['untimed_count']) ? (' · ' . (int) $wDay['untimed_count'] . ' untimed') : ''; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Flexible / Duration-Needed Lane -->
                            <div class="cnm-wp-cal-flex-row" id="cnmWpCalFlexRow" <?php echo !$hasAnyFlexibleInWeek ? 'hidden' : ''; ?>>
                                <div class="cnm-wp-cal-flex-label">Flexible / Untimed</div>
                                <?php foreach ($weekDays as $wDay): ?>
                                    <div class="cnm-wp-cal-flex-cell" data-flex-day="<?php echo esc_attr((string) $wDay['date']); ?>">
                                        <?php foreach (($wDay['flexible_blocks'] ?? []) as $fb): ?>
                                            <button type="button"
                                                    class="cnm-wp-flex-chip"
                                                    data-wp-open-task="<?php echo esc_attr((string) $fb['id']); ?>"
                                                    data-task-id="<?php echo esc_attr((string) $fb['id']); ?>"
                                                    title="<?php echo esc_attr((string) $fb['title'] . ' (' . (string) $fb['duration_formatted'] . ')'); ?>">
                                                <span class="cnm-wp-flex-chip__title"><?php echo esc_html((string) $fb['title']); ?></span>
                                                <span class="cnm-wp-flex-chip__meta">
                                                    <?php echo esc_html((string) $fb['subject']); ?> &middot; <?php echo esc_html((string) $fb['duration_formatted']); ?>
                                                </span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Unified Time Scale Body (PX_PER_MINUTE = 1.5) -->
                            <?php $gridHeightPx = (float) ($calGrid['total_height_px'] ?? 1170); ?>
                            <div class="cnm-wp-cal-body"
                                 id="cnmWpCalBody"
                                 data-grid-start-minutes="<?php echo esc_attr((string) ($calGrid['start_minutes'] ?? 480)); ?>"
                                 data-grid-end-minutes="<?php echo esc_attr((string) ($calGrid['end_minutes'] ?? 1260)); ?>"
                                 data-px-per-minute="<?php echo esc_attr((string) ($calGrid['px_per_minute'] ?? 1.5)); ?>">
                                <div class="cnm-wp-cal-time-axis" id="cnmWpCalTimeAxis" style="height: <?php echo esc_attr((string) $gridHeightPx); ?>px;">
                                    <?php
                                    $ticks = is_array($calGrid['ticks'] ?? null) ? $calGrid['ticks'] : [];
                                    $tickCount = count($ticks);
                                    foreach ($ticks as $tIdx => $tick):
                                        if (empty($tick['is_hour']) && ($tickCount > 16)) {
                                            continue;
                                        }
                                        $tickCls = 'cnm-wp-cal-time-tick';
                                        if ($tIdx === 0) {
                                            $tickCls .= ' cnm-wp-cal-time-tick--first';
                                        } elseif ($tIdx === $tickCount - 1) {
                                            $tickCls .= ' cnm-wp-cal-time-tick--last';
                                        }
                                    ?>
                                        <span class="<?php echo esc_attr($tickCls); ?>" style="top: <?php echo esc_attr((string) $tick['top_px']); ?>px;">
                                            <?php echo esc_html((string) $tick['label']); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <?php foreach ($weekDays as $wDay): ?>
                                    <div class="cnm-wp-cal-day-col<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?>"
                                         data-cal-day="<?php echo esc_attr((string) $wDay['date']); ?>"
                                         style="height: <?php echo esc_attr((string) $gridHeightPx); ?>px;">
                                        <!-- Horizontal Time Gridlines -->
                                        <?php foreach ($ticks as $tick): ?>
                                            <div class="cnm-wp-cal-gridline<?php echo !empty($tick['is_hour']) ? ' cnm-wp-cal-gridline--hour' : ''; ?>"
                                                 style="top: <?php echo esc_attr((string) $tick['top_px']); ?>px;"></div>
                                        <?php endforeach; ?>

                                        <!-- Unavailable Hatched Segments -->
                                        <?php foreach (($wDay['unavailable_segments'] ?? []) as $uSeg): ?>
                                            <div class="cnm-wp-cal-unavail-seg"
                                                 style="top: <?php echo esc_attr((string) $uSeg['top_px']); ?>px; height: <?php echo esc_attr((string) $uSeg['height_px']); ?>px;"></div>
                                        <?php endforeach; ?>

                                        <!-- Open Scheduling Windows -->
                                        <?php foreach (($wDay['open_windows'] ?? []) as $oWin): ?>
                                            <div class="cnm-wp-cal-open-seg"
                                                 style="top: <?php echo esc_attr((string) $oWin['top_px']); ?>px; height: <?php echo esc_attr((string) $oWin['height_px']); ?>px;"></div>
                                        <?php endforeach; ?>

                                        <!-- Fixed Commitments -->
                                        <?php foreach (($wDay['fixed_commitments'] ?? []) as $fc): ?>
                                            <div class="cnm-wp-cal-fixed"
                                                 data-fixed-commitment-id="<?php echo esc_attr((string) $fc['id']); ?>"
                                                 data-start-minutes="<?php echo esc_attr((string) $fc['start_minutes']); ?>"
                                                 data-duration-minutes="<?php echo esc_attr((string) $fc['duration']); ?>"
                                                 style="top: <?php echo esc_attr((string) $fc['top_px']); ?>px; height: <?php echo esc_attr((string) $fc['height_px']); ?>px;"
                                                 title="<?php echo esc_attr((string) $fc['start_time'] . '–' . (string) $fc['end_time'] . ' · ' . (string) $fc['title'] . ' · Fixed commitment'); ?>">
                                                <span class="cnm-wp-cal-fixed__time"><?php echo esc_html((string) $fc['start_time']); ?> – <?php echo esc_html((string) $fc['end_time']); ?></span>
                                                <span class="cnm-wp-cal-fixed__title"><?php echo esc_html((string) $fc['title']); ?> &middot; Fixed</span>
                                            </div>
                                        <?php endforeach; ?>

                                        <!-- Timed Flexible Study Blocks -->
                                        <?php foreach (($wDay['timed_blocks'] ?? []) as $tb):
                                            $laneCount = max(1, (int) ($tb['lane_count'] ?? 1));
                                            $laneIndex = max(0, (int) ($tb['lane_index'] ?? 0));
                                            $leftCss = $laneCount > 1
                                                ? sprintf('calc(%d * (100%% / %d) + 2px)', $laneIndex, $laneCount)
                                                : '3px';
                                            $widthCss = $laneCount > 1
                                                ? sprintf('calc((100%% / %d) - 4px)', $laneCount)
                                                : 'calc(100% - 6px)';
                                            $subjKey = (string) ($tb['subject_key'] ?? 'general');
                                            $blockCls = 'cnm-wp-cal-block cnm-wp-cal-block--' . $subjKey;
                                            if (!empty($tb['has_overlap_conflict'])) {
                                                $blockCls .= ' is-conflict-overlap';
                                            } elseif (!empty($tb['has_window_conflict'])) {
                                                $blockCls .= ' is-conflict-window';
                                            }
                                            $fullAria = sprintf(
                                                '%s, %s, %s to %s, %s, %s',
                                                (string) $tb['title'],
                                                (string) $tb['subject'],
                                                (string) $tb['start_time'],
                                                (string) $tb['end_time'],
                                                (string) $tb['duration_formatted'],
                                                !empty($tb['is_completed']) ? 'Reported complete' : 'Planned'
                                            );
                                        ?>
                                            <button type="button"
                                                    class="<?php echo esc_attr($blockCls); ?>"
                                                    <?php echo $canEdit ? 'draggable="true"' : ''; ?>
                                                    data-wp-open-task="<?php echo esc_attr((string) $tb['id']); ?>"
                                                    data-task-id="<?php echo esc_attr((string) $tb['id']); ?>"
                                                    data-scheduled-date="<?php echo esc_attr((string) $wDay['date']); ?>"
                                                    data-start-time="<?php echo esc_attr((string) $tb['start_time']); ?>"
                                                    data-start-minutes="<?php echo esc_attr((string) $tb['start_minutes']); ?>"
                                                    data-duration-minutes="<?php echo esc_attr((string) $tb['duration']); ?>"
                                                    data-lane-index="<?php echo esc_attr((string) $laneIndex); ?>"
                                                    data-lane-count="<?php echo esc_attr((string) $laneCount); ?>"
                                                    style="top: <?php echo esc_attr((string) $tb['top_px']); ?>px; height: <?php echo esc_attr((string) $tb['height_px']); ?>px; left: <?php echo esc_attr($leftCss); ?>; width: <?php echo esc_attr($widthCss); ?>;"
                                                    title="<?php echo esc_attr($fullAria); ?>"
                                                    aria-label="<?php echo esc_attr($fullAria); ?>">
                                                <span class="cnm-wp-cal-block__top">
                                                    <span><?php echo esc_html((string) $tb['start_time']); ?> – <?php echo esc_html((string) $tb['end_time']); ?></span>
                                                    <span aria-hidden="true">&#8942;</span>
                                                </span>
                                                <span class="cnm-wp-cal-block__subj"><?php echo esc_html((string) $tb['subject']); ?></span>
                                                <span class="cnm-wp-cal-block__title"><?php echo esc_html((string) $tb['title']); ?></span>
                                                <span class="cnm-wp-cal-block__dur"><?php echo esc_html((string) $tb['duration_formatted']); ?></span>
                                                <?php if (!empty($tb['has_overlap_conflict'])): ?>
                                                    <span class="cnm-wp-conflict-tag">Overlap</span>
                                                <?php elseif (!empty($tb['has_window_conflict'])): ?>
                                                    <span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>
                                                <?php endif; ?>
                                                <span class="cnm-wp-cal-block__status <?php echo !empty($tb['is_completed']) ? 'cnm-wp-cal-block__status--done' : 'cnm-wp-cal-block__status--planned'; ?>">
                                                    <?php echo !empty($tb['is_completed']) ? '✓ Reported complete' : '○ Planned'; ?>
                                                </span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Explained Calendar Legend -->
                            <div class="cnm-wp-cal-legend" aria-label="Calendar visual legend">
                                <span class="cnm-wp-legend-item">
                                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--unavail" aria-hidden="true"></span>
                                    <span>Unavailable (outside your availability)</span>
                                </span>
                                <span class="cnm-wp-legend-item">
                                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--open" aria-hidden="true"></span>
                                    <span>Open scheduling window</span>
                                </span>
                                <span class="cnm-wp-legend-item">
                                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--fixed" aria-hidden="true"></span>
                                    <span>Fixed commitment</span>
                                </span>
                                <span class="cnm-wp-legend-item">
                                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--conflict" aria-hidden="true"></span>
                                    <span>Overlap conflict (tasks never auto-shifted)</span>
                                </span>
                            </div>
                        </div>

                        <!-- 5B. Desktop List View (Hidden by Default, Toggled by "List" Tab) -->
                        <div class="cnm-wp-list-view" id="cnmWpDesktopListView" hidden></div>

                        <!-- 5C. Separate Unscheduled Work Area (Strictly Excluded from Allocated Time) -->
                        <section class="cnm-wp-unscheduled-tray" id="cnmWpUnscheduledSection" aria-labelledby="cnmWpUnscheduledHeading">
                            <div class="cnm-wp-unscheduled-head">
                                <h2 id="cnmWpUnscheduledHeading">
                                    <span>Unscheduled this week (<span id="cnmWpUnscheduledCount"><?php echo count($unscheduledTasks); ?></span>)</span>
                                    <span class="cnm-wp-unscheduled-note">&middot; Not included in allocated time</span>
                                </h2>
                                <?php if ($canEdit): ?>
                                    <span class="cnm-wp-unscheduled-note">Move with drag or Choose a time &rarr;</span>
                                <?php endif; ?>
                            </div>

                            <div class="cnm-wp-unscheduled-list" id="cnmWpUnscheduledList">
                                <?php if (empty($unscheduledTasks)): ?>
                                    <div style="font-size:13.5px; color:var(--rh-muted); padding:6px 2px;">
                                        No unscheduled tasks waiting right now. You can park tasks here without affecting allocated study time.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($unscheduledTasks as $uTask): ?>
                                        <div class="cnm-wp-unscheduled-item"
                                             data-unscheduled-task-id="<?php echo esc_attr((string) $uTask['id']); ?>"
                                             <?php echo $canEdit ? 'draggable="true"' : ''; ?>>
                                            <div class="cnm-wp-unscheduled-item__info">
                                                <div class="cnm-wp-unscheduled-item__title"><?php echo esc_html((string) $uTask['title']); ?></div>
                                                <div class="cnm-wp-unscheduled-item__meta">
                                                    <span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--<?php echo esc_attr((string) ($uTask['subject_key'] ?? 'general')); ?>">
                                                        <span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>
                                                        <?php echo esc_html((string) $uTask['subject']); ?>
                                                    </span>
                                                    <?php if (!empty($uTask['is_untimed'])): ?>
                                                        <span class="cnm-wp-duration-needed-pill">Duration needed</span>
                                                    <?php else: ?>
                                                        <span><?php echo esc_html((string) $uTask['duration_formatted']); ?></span>
                                                    <?php endif; ?>
                                                    <span>&middot; <?php echo esc_html((string) ($uTask['source_label'] ?? 'Weekly Planner')); ?></span>
                                                </div>
                                            </div>
                                            <div class="cnm-wp-banner__actions">
                                                <?php if ($canEdit): ?>
                                                    <button type="button" class="cnm-wp-btn" data-wp-move-task="<?php echo esc_attr((string) $uTask['id']); ?>">
                                                        Choose a time &rarr;
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="cnm-wp-btn cnm-wp-btn--subtle"
                                                        data-wp-open-task="<?php echo esc_attr((string) $uTask['id']); ?>"
                                                        aria-label="Open details for <?php echo esc_attr((string) $uTask['title']); ?>">
                                                    &#8942; More
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>
                    </div>

                    <!-- 5D. Right Rail: Blueprint Milestone Context (with Collapsed Priority Explanations) & Suggested Work -->
                    <aside class="cnm-wp-right-rail" aria-label="Blueprint context and suggested work">
                        <section class="cnm-wp-side-card" id="cnmWpBlueprintContextCard" aria-labelledby="cnmWpMilestoneHeading">
                            <div class="cnm-wp-side-eyebrow">
                                <span aria-hidden="true">&#9873;</span>
                                <span><?php echo esc_html((string) ($bpContext['eyebrow'] ?? "THIS PHASE'S MILESTONE")); ?></span>
                            </div>
                            <h2 class="cnm-wp-milestone-title" id="cnmWpMilestoneHeading">
                                <?php echo esc_html((string) ($bpContext['milestone_title'] ?? 'No active Blueprint milestone yet')); ?>
                            </h2>
                            <?php if (!empty($bpContext['target_label'])): ?>
                                <div class="cnm-wp-milestone-target" id="cnmWpMilestoneTarget">
                                    <?php echo esc_html((string) $bpContext['target_label']); ?>
                                </div>
                            <?php endif; ?>
                            <a class="cnm-wp-btn cnm-wp-btn--link"
                               id="cnmWpViewBlueprintLink"
                               href="<?php echo esc_url((string) ($bpContext['blueprint_url'] ?? site_url('/dashboard/refocus/blueprint'))); ?>"
                               style="padding-left:0; justify-content:flex-start;">
                                View blueprint &rarr;
                            </a>

                            <?php if (!empty($bpContext['priorities'])): ?>
                                <details class="cnm-wp-collapsible" id="cnmWpBlueprintPrioritiesDetails">
                                    <summary>
                                        <span>Priority explanations (<?php echo count($bpContext['priorities']); ?>)</span>
                                        <span aria-hidden="true">&#9662;</span>
                                    </summary>
                                    <div class="cnm-wp-prio-explain-list">
                                        <?php foreach ($bpContext['priorities'] as $bpPrio): ?>
                                            <div class="cnm-wp-prio-explain-item">
                                                <strong><?php echo esc_html((string) $bpPrio['subject']); ?> &middot; <?php echo esc_html((string) $bpPrio['chapter']); ?></strong>
                                                <div style="color:var(--rh-muted); margin-top:2px;"><?php echo esc_html((string) $bpPrio['reason']); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </section>

                        <section class="cnm-wp-side-card" id="cnmWpSuggestionsCard" aria-labelledby="cnmWpSuggestionsHeading">
                            <div class="cnm-wp-side-eyebrow">
                                <span aria-hidden="true">&#128161;</span>
                                <span id="cnmWpSuggestionsHeading">Suggested work</span>
                            </div>
                            <p style="margin:0 0 10px; font-size:12.5px; color:var(--rh-muted);">
                                Informed by Rank Snapshot, Mock Autopsy &amp; due revision. Reviewing never schedules work automatically.
                            </p>
                            <div class="cnm-wp-suggestions-list" id="cnmWpSuggestionsList">
                                <?php if (empty($suggestions)): ?>
                                    <div style="font-size:13px; color:var(--rh-muted);">
                                        No unscheduled suggestions right now. Complete a Rank Snapshot chapter or Mock Autopsy to surface targeted recommendations.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($suggestions as $sug): ?>
                                        <div class="cnm-wp-suggestion-card" data-suggestion-id="<?php echo esc_attr((string) $sug['suggestion_id']); ?>">
                                            <div class="cnm-wp-suggestion-card__title"><?php echo esc_html((string) $sug['title']); ?></div>
                                            <div class="cnm-wp-suggestion-card__source">
                                                <?php echo esc_html((string) $sug['subject']); ?> &middot; <?php echo esc_html((string) $sug['source_badge']); ?>
                                            </div>
                                            <div class="cnm-wp-suggestion-card__foot">
                                                <span style="font-size:12px; color:var(--rh-subtle);"><?php echo (int) ($sug['suggested_duration'] ?? 45); ?> min</span>
                                                <?php if ($canEdit): ?>
                                                    <button type="button"
                                                            class="cnm-wp-btn cnm-wp-btn--link"
                                                            data-wp-review-suggestion="<?php echo esc_attr((string) $sug['suggestion_id']); ?>"
                                                            style="padding:4px 8px;">
                                                        Review &rarr;
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>
                    </aside>
                </div>

                <!-- 6. MOBILE SELECTED-DAY AGENDA (<= 959px; Readable Agenda Cards, Zero Shrunk 7-Column Grid) -->
                <section class="cnm-wp-mobile-agenda" id="cnmWpMobileAgenda" aria-label="Selected day agenda">
                    <!-- Compact 7-Day Selector Strip (>= 44x44px Touch Targets) -->
                    <div class="cnm-wp-mobile-day-strip" id="cnmWpMobileDayStrip" role="tablist" aria-label="Select day of week">
                        <?php foreach ($weekDays as $wDay): ?>
                            <button type="button"
                                    role="tab"
                                    aria-selected="<?php echo !empty($wDay['is_selected']) ? 'true' : 'false'; ?>"
                                    class="cnm-wp-mobile-day-pill<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?><?php echo !empty($wDay['is_selected']) ? ' is-selected' : ''; ?>"
                                    data-wp-select-day="<?php echo esc_attr((string) $wDay['date']); ?>">
                                <span class="cnm-wp-mobile-day-pill__dow"><?php echo esc_html((string) $wDay['day_short']); ?></span>
                                <span class="cnm-wp-mobile-day-pill__num"><?php echo esc_html((string) $wDay['day_number']); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div class="cnm-wp-mobile-day-heading">
                        <h2 id="cnmWpMobileDayTitle">
                            <?php echo esc_html((string) ($selectedDayModel['full_day_label'] ?? 'Selected day')); ?>
                        </h2>
                        <span id="cnmWpMobileDayAllocated">
                            <?php echo esc_html((string) ($selectedDayModel['allocated_label'] ?? '0h')); ?> allocated today
                        </span>
                    </div>

                    <div class="cnm-wp-agenda-cards" id="cnmWpMobileAgendaCards">
                        <?php
                        $mobileItems = is_array($selectedDayModel['agenda_items'] ?? null) ? $selectedDayModel['agenda_items'] : [];
                        if (empty($mobileItems)):
                        ?>
                            <div class="cnm-wp-agenda-card">
                                <p style="margin:0; color:var(--rh-muted); font-size:14.5px;">
                                    No study blocks or fixed commitments scheduled on <?php echo esc_html((string) ($selectedDayModel['full_day_label'] ?? 'this day')); ?>.
                                </p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($mobileItems as $mItem): ?>
                                <?php if (($mItem['item_kind'] ?? '') === 'fixed_commitment'): ?>
                                    <div class="cnm-wp-agenda-card cnm-wp-agenda-card--fixed">
                                        <div class="cnm-wp-agenda-card__meta">
                                            <span><?php echo esc_html((string) $mItem['start_time']); ?> – <?php echo esc_html((string) $mItem['end_time']); ?></span>
                                            <span><?php echo (int) $mItem['duration']; ?> min</span>
                                        </div>
                                        <h3 class="cnm-wp-agenda-card__title"><?php echo esc_html((string) $mItem['title']); ?> &middot; Fixed</h3>
                                    </div>
                                <?php else: ?>
                                    <article class="cnm-wp-agenda-card cnm-wp-agenda-card--<?php echo esc_attr((string) ($mItem['subject_key'] ?? 'general')); ?>"
                                             data-mobile-task-id="<?php echo esc_attr((string) $mItem['id']); ?>">
                                        <div class="cnm-wp-agenda-card__meta">
                                            <span>
                                                <?php echo !empty($mItem['start_time']) ? esc_html((string) $mItem['start_time'] . (!empty($mItem['end_time']) ? (' – ' . $mItem['end_time']) : '')) : 'Flexible time'; ?>
                                            </span>
                                            <?php if (!empty($mItem['is_untimed'])): ?>
                                                <span class="cnm-wp-duration-needed-pill">Duration needed</span>
                                            <?php else: ?>
                                                <span><?php echo esc_html((string) $mItem['duration_formatted']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--<?php echo esc_attr((string) ($mItem['subject_key'] ?? 'general')); ?>">
                                                <span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>
                                                <?php echo esc_html((string) $mItem['subject']); ?>
                                            </span>
                                        </div>
                                        <h3 class="cnm-wp-agenda-card__title"><?php echo esc_html((string) $mItem['title']); ?></h3>
                                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:13px; font-weight:700;">
                                            <span style="color:<?php echo !empty($mItem['is_completed']) ? '#4ADE80' : '#E2E8F0'; ?>;">
                                                <?php echo !empty($mItem['is_completed']) ? '✓ Reported complete' : '○ Planned'; ?>
                                            </span>
                                            <span style="color:var(--rh-subtle); font-weight:500;">&middot; <?php echo esc_html((string) ($mItem['source_label'] ?? 'Weekly Planner')); ?></span>
                                            <?php if (!empty($mItem['has_overlap_conflict'])): ?>
                                                <span class="cnm-wp-conflict-tag">Overlap</span>
                                            <?php endif; ?>
                                            <?php if (!empty($mItem['has_window_conflict'])): ?>
                                                <span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($mItem['completion_criterion'])): ?>
                                            <div class="cnm-wp-agenda-card__crit">
                                                <strong style="color:var(--rh-text);">Done means:</strong> <?php echo esc_html((string) $mItem['completion_criterion']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="cnm-wp-agenda-card__actions">
                                            <button type="button" class="cnm-wp-btn" data-wp-open-task="<?php echo esc_attr((string) $mItem['id']); ?>">
                                                Open task
                                            </button>
                                            <?php if ($canEdit): ?>
                                                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-move-task="<?php echo esc_attr((string) $mItem['id']); ?>">
                                                    &#8942; Move
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Mobile Collapsible Accordions: Unscheduled, Suggested Work & Blueprint Context -->
                    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileUnscheduledDetails">
                        <summary>
                            <span>Unscheduled this week &middot; <span id="cnmWpMobileUnschedCount"><?php echo count($unscheduledTasks); ?></span> (Not in allocated time)</span>
                            <span aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-wp-mobile-accordion__body" id="cnmWpMobileUnscheduledList">
                            <?php if (empty($unscheduledTasks)): ?>
                                <div style="font-size:13.5px; color:var(--rh-muted);">No unscheduled tasks.</div>
                            <?php else: ?>
                                <?php foreach ($unscheduledTasks as $uTask): ?>
                                    <div class="cnm-wp-unscheduled-item">
                                        <div class="cnm-wp-unscheduled-item__info">
                                            <div class="cnm-wp-unscheduled-item__title"><?php echo esc_html((string) $uTask['title']); ?></div>
                                            <div class="cnm-wp-unscheduled-item__meta">
                                                <span><?php echo esc_html((string) $uTask['subject']); ?></span>
                                                <span>&middot; <?php echo esc_html((string) $uTask['duration_formatted']); ?></span>
                                            </div>
                                        </div>
                                        <div class="cnm-wp-banner__actions">
                                            <?php if ($canEdit): ?>
                                                <button type="button" class="cnm-wp-btn" data-wp-move-task="<?php echo esc_attr((string) $uTask['id']); ?>">Choose a time &rarr;</button>
                                            <?php endif; ?>
                                            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-open-task="<?php echo esc_attr((string) $uTask['id']); ?>">Open</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>

                    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileSuggestionsDetails">
                        <summary>
                            <span>Suggested work &middot; <span id="cnmWpMobileSugCount"><?php echo count($suggestions); ?></span> items</span>
                            <span aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-wp-mobile-accordion__body" id="cnmWpMobileSuggestionsList">
                            <?php if (empty($suggestions)): ?>
                                <div style="font-size:13.5px; color:var(--rh-muted);">No suggestions right now.</div>
                            <?php else: ?>
                                <?php foreach ($suggestions as $sug): ?>
                                    <div class="cnm-wp-suggestion-card">
                                        <div class="cnm-wp-suggestion-card__title"><?php echo esc_html((string) $sug['title']); ?></div>
                                        <div class="cnm-wp-suggestion-card__source"><?php echo esc_html((string) $sug['subject']); ?> &middot; <?php echo esc_html((string) $sug['source_badge']); ?></div>
                                        <?php if ($canEdit): ?>
                                            <button type="button" class="cnm-wp-btn" data-wp-review-suggestion="<?php echo esc_attr((string) $sug['suggestion_id']); ?>">
                                                Review suggestion &rarr;
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>

                    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileBlueprintDetails">
                        <summary>
                            <span>Phase milestone &middot; <?php echo esc_html((string) ($bpContext['milestone_title'] ?? '90-Day Blueprint')); ?></span>
                            <span aria-hidden="true">&#9662;</span>
                        </summary>
                        <div class="cnm-wp-mobile-accordion__body">
                            <?php if (!empty($bpContext['target_label'])): ?>
                                <div style="font-size:13.5px; color:var(--rh-muted);"><?php echo esc_html((string) $bpContext['target_label']); ?></div>
                            <?php endif; ?>
                            <a class="cnm-wp-btn" href="<?php echo esc_url((string) ($bpContext['blueprint_url'] ?? site_url('/dashboard/refocus/blueprint'))); ?>">
                                View 90-Day Blueprint &rarr;
                            </a>
                        </div>
                    </details>

                    <?php if ($canEdit): ?>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpMobileAddTaskBtn" style="width:100%;">
                            + Add study block
                        </button>
                        <button type="button" class="cnm-wp-btn" id="cnmWpMobileAvailabilityBtn" style="width:100%;">
                            Availability &amp; commitments
                        </button>
                    <?php endif; ?>
                </section>

                <!-- ═════════════════════════════════════════════════════════════════
                     7. TASK DRAWER / SHEET (Create, Edit, Outcome, Provenance, Links)
                ══════════════════════════════════════════════════════════════════ -->
                <div class="cnm-wp-overlay-backdrop" id="cnmWpDrawerBackdrop" hidden></div>
                <aside class="cnm-wp-drawer"
                       id="cnmWpTaskDrawer"
                       role="dialog"
                       aria-modal="true"
                       aria-labelledby="cnmWpDrawerHeading"
                       hidden>
                    <div class="cnm-wp-drawer__header">
                        <div>
                            <div class="cnm-wp-drawer__eyebrow" id="cnmWpDrawerEyebrow">STUDY BLOCK</div>
                            <h2 class="cnm-wp-drawer__title" id="cnmWpDrawerHeading">Task details</h2>
                        </div>
                        <button type="button" class="cnm-wp-btn" id="cnmWpDrawerCloseBtn" aria-label="Close task drawer">
                            &#10005; Close
                        </button>
                    </div>

                    <div class="cnm-wp-drawer__body">
                        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpDrawerErrorBox" role="alert" hidden>
                            <div id="cnmWpDrawerErrorText"></div>
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpDrawerRetryBtn" hidden>Retry</button>
                        </div>

                        <!-- Provenance / Source & Priority Reason Box -->
                        <div class="cnm-wp-info-box" id="cnmWpDrawerProvenanceBox">
                            <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                                <span>Source: <strong id="cnmWpDrawerSourceLabel">Weekly Planner</strong></span>
                                <span id="cnmWpDrawerCanonicalIdLabel" style="font-size:12px; color:var(--rh-subtle);"></span>
                            </div>
                            <div id="cnmWpDrawerPriorityReasonText" style="margin-top:4px; color:var(--rh-muted); font-size:13px;" hidden></div>
                        </div>

                        <!-- Linked Study Destinations (Lesson / Practice / Focus Block) -->
                        <div class="cnm-wp-info-box" id="cnmWpDrawerDestinationsBox" hidden>
                            <div style="font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:0.05em; color:var(--rh-gold); margin-bottom:8px;">
                                Study destinations
                            </div>
                            <div id="cnmWpDrawerDestinationsLinks" style="display:flex; gap:8px; flex-wrap:wrap;"></div>
                        </div>

                        <!-- Task Form Fields -->
                        <form id="cnmWpTaskForm" novalidate>
                            <input type="hidden" id="cnmWpFieldTaskId" value="">
                            <input type="hidden" id="cnmWpFieldCurrentDate" value="">
                            <input type="hidden" id="cnmWpFieldActionId" value="">
                            <input type="hidden" id="cnmWpFieldSource" value="planner">

                            <div style="display:flex; flex-direction:column; gap:12px;">
                                <div class="cnm-wp-field">
                                    <label for="cnmWpFieldTitle">Title *</label>
                                    <input type="text" class="cnm-wp-input" id="cnmWpFieldTitle" required maxlength="180" placeholder="e.g., Rotational Motion — Moment of inertia checkpoint">
                                </div>

                                <div class="cnm-wp-form-grid">
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldSubject">Subject</label>
                                        <select class="cnm-wp-select" id="cnmWpFieldSubject">
                                            <option value="Physics">Physics</option>
                                            <option value="Chemistry">Chemistry</option>
                                            <?php if ($isNeet): ?>
                                                <option value="Biology" selected>Biology</option>
                                            <?php else: ?>
                                                <option value="Mathematics" selected>Mathematics</option>
                                                <option value="Biology">Biology</option>
                                            <?php endif; ?>
                                            <option value="General">General</option>
                                        </select>
                                    </div>
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldTaskType">Work type</label>
                                        <select class="cnm-wp-select" id="cnmWpFieldTaskType">
                                            <option value="Theory">Theory / Concept</option>
                                            <option value="Problem Solving">Problem Solving</option>
                                            <option value="Practice">Practice</option>
                                            <option value="Revision">Revision</option>
                                            <option value="Mock Review">Mock Review</option>
                                            <option value="Study">Study</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="cnm-wp-form-grid">
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldChapter">Chapter</label>
                                        <input type="text" class="cnm-wp-input" id="cnmWpFieldChapter" list="cnmWpCanonicalChaptersList" maxlength="140" placeholder="e.g., Rotational Motion">
                                        <datalist id="cnmWpCanonicalChaptersList">
                                            <?php
                                            $wpCatalog = \CNM\Dashboard\Services\ChapterWeightageData::getEnrichedCatalogForExam($isNeet ? 'NEET' : 'JEE');
                                            foreach ($wpCatalog as $wpSubj => $wpClasses):
                                                foreach ($wpClasses as $wpCls => $wpChaps):
                                                    foreach ($wpChaps as $wpCh):
                                                        $wpLabel = sprintf('%s · %s (%s%s)', $wpSubj, $wpCls, (string) $wpCh['weightage_label'], !empty($wpCh['yield_short']) ? ' · ' . $wpCh['yield_short'] : '');
                                            ?>
                                                <option value="<?php echo esc_attr((string) $wpCh['clean_title']); ?>" label="<?php echo esc_attr($wpLabel); ?>"></option>
                                            <?php
                                                    endforeach;
                                                endforeach;
                                            endforeach;
                                            ?>
                                        </datalist>
                                    </div>
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldSubtopic">Subtopic (optional)</label>
                                        <input type="text" class="cnm-wp-input" id="cnmWpFieldSubtopic" maxlength="140" placeholder="e.g., Parallel-axis theorem">
                                    </div>
                                </div>

                                <div class="cnm-wp-field">
                                    <label for="cnmWpFieldObjective">Objective</label>
                                    <textarea class="cnm-wp-textarea" id="cnmWpFieldObjective" rows="2" placeholder="What specific skill or understanding is this block targeting?"></textarea>
                                </div>

                                <div class="cnm-wp-field">
                                    <label for="cnmWpFieldCriterion">Completion criterion (&ldquo;Done means&rdquo;)</label>
                                    <textarea class="cnm-wp-textarea" id="cnmWpFieldCriterion" rows="2" placeholder="e.g., Solve 6 problems independently without looking at worked solutions."></textarea>
                                    <div id="cnmWpCriterionResetNotice" style="font-size:12.5px; color:var(--rh-attention-text);" hidden>
                                        Note: Changing a completed task&rsquo;s title, objective, or completion criterion requires fresh completion while keeping your prior outcome in history.
                                    </div>
                                </div>

                                <div class="cnm-wp-form-grid">
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldPlacement">Schedule status</label>
                                        <select class="cnm-wp-select" id="cnmWpFieldPlacement">
                                            <option value="scheduled">Scheduled on a date</option>
                                            <option value="unscheduled">Unscheduled (not in allocated time)</option>
                                        </select>
                                    </div>
                                    <div class="cnm-wp-field" id="cnmWpDateFieldWrap">
                                        <label for="cnmWpFieldDate">Scheduled date</label>
                                        <input type="date" class="cnm-wp-input" id="cnmWpFieldDate">
                                    </div>
                                </div>

                                <div class="cnm-wp-form-grid" id="cnmWpTimingFieldsWrap">
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldStartTime">Start time</label>
                                        <input type="time" class="cnm-wp-input" id="cnmWpFieldStartTime" step="900">
                                        <label class="cnm-wp-checkbox-row" style="min-height:38px; font-size:13px;">
                                            <input type="checkbox" id="cnmWpFieldFlexibleTime">
                                            <span>Flexible time on this day</span>
                                        </label>
                                    </div>

                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldDuration">Estimated duration (minutes)</label>
                                        <input type="number" class="cnm-wp-input" id="cnmWpFieldDuration" min="5" max="480" step="5" value="60">
                                        <label class="cnm-wp-checkbox-row" style="min-height:38px; font-size:13px;">
                                            <input type="checkbox" id="cnmWpFieldUntimed">
                                            <span>Leave untimed (&ldquo;Duration needed&rdquo;)</span>
                                        </label>
                                    </div>
                                </div>

                                <div class="cnm-wp-preset-pills" id="cnmWpDurationPresets" aria-label="Quick duration presets">
                                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="30">30m</button>
                                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="45">45m</button>
                                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="60">60m</button>
                                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="90">90m</button>
                                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="120">120m</button>
                                </div>

                                <div class="cnm-wp-form-grid">
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldPriority">Priority</label>
                                        <select class="cnm-wp-select" id="cnmWpFieldPriority">
                                            <option value="High">High</option>
                                            <option value="Medium" selected>Medium</option>
                                            <option value="Low">Low</option>
                                        </select>
                                    </div>
                                    <div class="cnm-wp-field">
                                        <label for="cnmWpFieldPriorityReason">Priority reason</label>
                                        <input type="text" class="cnm-wp-input" id="cnmWpFieldPriorityReason" maxlength="200" placeholder="Why this matters this week">
                                    </div>
                                </div>

                                <div class="cnm-wp-field" id="cnmWpNotesFieldWrap">
                                    <label for="cnmWpFieldNotes">Notes</label>
                                    <textarea class="cnm-wp-textarea" id="cnmWpFieldNotes" rows="2" placeholder="Optional study notes"></textarea>
                                </div>
                            </div>
                        </form>

                        <!-- Existing Outcome State & Completion History -->
                        <section class="cnm-wp-info-box" id="cnmWpDrawerOutcomeSection" aria-labelledby="cnmWpOutcomeHeading" hidden>
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                                <strong id="cnmWpOutcomeHeading">Outcome state (self-reported)</strong>
                                <span id="cnmWpOutcomeStatusBadge" style="font-weight:800;"></span>
                            </div>

                            <?php if ($canEdit): ?>
                                <div id="cnmWpCompleteControls">
                                    <div class="cnm-wp-field" style="margin-bottom:8px;">
                                        <label for="cnmWpCompletionNoteInput">Outcome note (private to student &amp; mentor)</label>
                                        <input type="text" class="cnm-wp-input" id="cnmWpCompletionNoteInput" placeholder="e.g., Solved 6/6 problems cleanly without hints">
                                    </div>
                                    <label class="cnm-wp-checkbox-row" style="margin-bottom:8px;">
                                        <input type="checkbox" id="cnmWpConfirmCriterionCheckbox" checked>
                                        <span>I met the completion criterion for this block</span>
                                    </label>
                                    <button type="button" class="cnm-wp-btn" id="cnmWpMarkCompleteBtn" style="border-color:var(--rh-emerald-border); color:#86EFAC;">
                                        ✓ Mark reported complete
                                    </button>
                                </div>
                                <div id="cnmWpReopenControls" hidden>
                                    <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpReopenTaskBtn">
                                        Reopen task (mark incomplete)
                                    </button>
                                </div>
                            <?php endif; ?>

                            <div class="cnm-wp-history-list" id="cnmWpCompletionHistoryList"></div>
                        </section>
                    </div>

                    <div class="cnm-wp-drawer__footer">
                        <?php if ($canEdit): ?>
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDrawerMoveBtn" hidden>
                                    Move / Reschedule
                                </button>
                                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDrawerUnscheduleBtn" hidden>
                                    Return to unscheduled
                                </button>
                                <button type="button" class="cnm-wp-btn cnm-wp-btn--danger" id="cnmWpDrawerRemoveBtn" hidden>
                                    Remove
                                </button>
                            </div>
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpDrawerSaveBtn">
                                    Save study block
                                </button>
                            </div>
                        <?php else: ?>
                            <span style="font-size:13px; color:var(--rh-muted);">Read-only parent view</span>
                            <button type="button" class="cnm-wp-btn" id="cnmWpDrawerDoneReadonlyBtn">Close</button>
                        <?php endif; ?>
                    </div>
                </aside>

                <!-- ═════════════════════════════════════════════════════════════════
                     8. ACCESSIBLE MOVE / RESCHEDULE MODAL (Works on Every Device)
                ══════════════════════════════════════════════════════════════════ -->
                <div class="cnm-wp-modal-wrap" id="cnmWpMoveModalWrap" hidden>
                    <div class="cnm-wp-modal cnm-wp-modal--compact" role="dialog" aria-modal="true" aria-labelledby="cnmWpMoveModalTitle">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                            <div>
                                <div class="cnm-wp-drawer__eyebrow">RESCHEDULE</div>
                                <h2 id="cnmWpMoveModalTitle" style="margin:2px 0 0; font-size:19px;">Move study block</h2>
                            </div>
                            <button type="button" class="cnm-wp-btn" id="cnmWpMoveModalCloseBtn" aria-label="Close reschedule dialog">&#10005;</button>
                        </div>

                        <div id="cnmWpMoveTaskSummary" style="font-size:14px; color:var(--rh-muted);"></div>
                        <input type="hidden" id="cnmWpMoveTaskId" value="">
                        <input type="hidden" id="cnmWpMoveCurrentDate" value="">

                        <div class="cnm-wp-field">
                            <label for="cnmWpMoveDestinationMode">Destination</label>
                            <select class="cnm-wp-select" id="cnmWpMoveDestinationMode">
                                <option value="scheduled">Schedule on a date</option>
                                <option value="unscheduled">Return to unscheduled (exclude from allocated time)</option>
                            </select>
                        </div>

                        <div id="cnmWpMoveDateWrap" style="display:flex; flex-direction:column; gap:12px;">
                            <div class="cnm-wp-field">
                                <label for="cnmWpMoveTargetDate">Target date</label>
                                <input type="date" class="cnm-wp-input" id="cnmWpMoveTargetDate">
                            </div>
                            <div class="cnm-wp-field">
                                <label for="cnmWpMoveTargetTime">Start time</label>
                                <input type="time" class="cnm-wp-input" id="cnmWpMoveTargetTime" step="900">
                                <label class="cnm-wp-checkbox-row" style="min-height:38px; font-size:13px;">
                                    <input type="checkbox" id="cnmWpMoveFlexibleCheckbox">
                                    <span>Flexible time (no specific start hour)</span>
                                </label>
                            </div>
                        </div>

                        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpMoveErrorBox" role="alert" hidden>
                            <span id="cnmWpMoveErrorText"></span>
                        </div>

                        <div style="display:flex; justify-content:flex-end; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpMoveCancelBtn">Cancel</button>
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpMoveConfirmBtn">Confirm move</button>
                        </div>
                    </div>
                </div>

                <!-- ═════════════════════════════════════════════════════════════════
                     9. AVAILABILITY, BUFFER & FIXED COMMITMENTS MODAL
                ══════════════════════════════════════════════════════════════════ -->
                <div class="cnm-wp-modal-wrap" id="cnmWpAvailabilityModalWrap" hidden>
                    <div class="cnm-wp-modal" role="dialog" aria-modal="true" aria-labelledby="cnmWpAvailModalTitle">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                            <div>
                                <div class="cnm-wp-drawer__eyebrow">HONEST CAPACITY &amp; WINDOWS</div>
                                <h2 id="cnmWpAvailModalTitle" style="margin:2px 0 0; font-size:20px;">Availability &amp; fixed commitments</h2>
                            </div>
                            <button type="button" class="cnm-wp-btn" id="cnmWpAvailCloseBtn" aria-label="Close availability settings">&#10005;</button>
                        </div>

                        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpAvailErrorBox" role="alert" hidden>
                            <span id="cnmWpAvailErrorText"></span>
                        </div>

                        <div class="cnm-wp-form-grid">
                            <div class="cnm-wp-field">
                                <label for="cnmWpAvailWeeklyHours">Weekly self-study budget (hours)</label>
                                <input type="number" class="cnm-wp-input" id="cnmWpAvailWeeklyHours" min="0.5" max="100" step="0.5" value="" placeholder="e.g., 15 (leave blank if unset)">
                                <span style="font-size:12px; color:var(--rh-subtle);">Your declared self-study budget—separate from open scheduling windows.</span>
                            </div>
                            <div class="cnm-wp-field">
                                <label for="cnmWpAvailBufferMinutes">Reserved weekly buffer (minutes)</label>
                                <input type="number" class="cnm-wp-input" id="cnmWpAvailBufferMinutes" min="0" max="1200" step="15" value="0">
                                <span style="font-size:12px; color:var(--rh-subtle);">Explicitly reserved capacity for catch-up or overrun.</span>
                            </div>
                        </div>

                        <label class="cnm-wp-checkbox-row">
                            <input type="checkbox" id="cnmWpAvailExcludedCheckbox" checked>
                            <span>My self-study budget already excludes fixed commitments (do not deduct them twice)</span>
                        </label>

                        <!-- Open Scheduling Windows (When work can fit — NOT automatically the study budget) -->
                        <div class="cnm-wp-info-box">
                            <div style="font-weight:800; margin-bottom:4px;">Open scheduling windows (optional)</div>
                            <div style="font-size:12.5px; color:var(--rh-muted); margin-bottom:10px;">
                                Describe when study blocks can fit on each day. Open windows do not automatically increase or set your weekly study budget.
                            </div>
                            <div id="cnmWpOpenWindowsRows" style="display:flex; flex-direction:column; gap:6px;"></div>
                        </div>

                        <!-- Fixed Commitments (Coaching, School, Classes) -->
                        <div class="cnm-wp-info-box">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                                <div>
                                    <div style="font-weight:800;">Fixed commitments</div>
                                    <div style="font-size:12.5px; color:var(--rh-muted);">Visibly block time windows on the calendar (e.g., Coaching, School lab).</div>
                                </div>
                                <button type="button" class="cnm-wp-btn" id="cnmWpAddCommitmentRowBtn">+ Add commitment</button>
                            </div>
                            <div id="cnmWpFixedCommitmentsRows" style="display:flex; flex-direction:column; gap:8px;"></div>
                        </div>

                        <div style="display:flex; justify-content:flex-end; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpAvailCancelBtn">Cancel</button>
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpAvailSaveBtn">Save availability</button>
                        </div>
                    </div>
                </div>

                <script type="application/json" id="cnmWpInitialData"><?php echo wp_json_encode($vm, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?></script>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php cnm_enqueue_print_script('js/refocus-weekly-planner.js', 'cnm-refocus-weekly-planner', [], true); ?>
<script>
(function () {
    'use strict';

    var strip = document.getElementById('cnmWpBalanceStrip');
    if (!strip) return;

    var summaryEl = document.getElementById('cnmWpBalanceSummary');
    var badgeEl = document.getElementById('cnmWpBurnoutBadge');
    var segPhys = document.getElementById('cnmWpMixPhys');
    var segChem = document.getElementById('cnmWpMixChem');
    var segMaths = document.getElementById('cnmWpMixMaths');
    var segRev = document.getElementById('cnmWpMixRev');
    var legendEl = document.getElementById('cnmWpMixLegend');

    function parseDurationText(txt) {
        var s = String(txt || '');
        var hMatch = s.match(/(\d+(?:\.\d+)?)\s*h/i);
        var mMatch = s.match(/(\d+)\s*m/i);
        var mins = 0;
        if (hMatch) mins += Math.round(parseFloat(hMatch[1]) * 60);
        if (mMatch) mins += parseInt(mMatch[1], 10);
        return mins > 0 ? mins : 30;
    }

    function bucketFor(subjText, titleText) {
        var s = (String(subjText || '') + ' ' + String(titleText || '')).toLowerCase();
        if (s.indexOf('physics') !== -1) return 'physics';
        if (s.indexOf('chem') !== -1) return 'chemistry';
        if (s.indexOf('math') !== -1 || s.indexOf('bio') !== -1 || s.indexOf('botany') !== -1 || s.indexOf('zoology') !== -1) return 'maths';
        return 'revision';
    }

    var isComputingBalance = false;
    var obs = null;

    function observeBalanceSources() {
        if (!obs) return;
        var calGrid = document.getElementById('cnmWpCalGrid');
        var flexRow = document.getElementById('cnmWpFlexibleRow');
        var mobAgenda = document.getElementById('cnmWpMobileAgenda');
        var fillEl = document.getElementById('cnmWpAllocationBarFill');
        if (calGrid) obs.observe(calGrid, { childList: true, subtree: true });
        if (flexRow) obs.observe(flexRow, { childList: true, subtree: true });
        if (mobAgenda) obs.observe(mobAgenda, { childList: true, subtree: true });
        if (fillEl) obs.observe(fillEl, { attributes: true, attributeFilter: ['data-ratio-pct', 'class'] });
    }

    function computeWeekBalance() {
        if (isComputingBalance) return;
        isComputingBalance = true;
        if (obs) obs.disconnect();
        try {
            var totals = { physics: 0, chemistry: 0, maths: 0, revision: 0 };
            var blockCount = 0;

            var calBlocks = document.querySelectorAll('.cnm-wp-cal-block');
            if (calBlocks.length) {
                for (var i = 0; i < calBlocks.length; i++) {
                    var b = calBlocks[i];
                    var mins = parseInt(b.getAttribute('data-duration-minutes') || '0', 10) || 30;
                    var subjEl = b.querySelector('.cnm-wp-cal-block__subj');
                    var titleEl = b.querySelector('.cnm-wp-cal-block__title');
                    var bucket = bucketFor(subjEl ? subjEl.textContent : '', titleEl ? titleEl.textContent : '');
                    totals[bucket] += mins;
                    blockCount++;
                }
            }

            var flexChips = document.querySelectorAll('.cnm-wp-flex-chip');
            for (var j = 0; j < flexChips.length; j++) {
                var ch = flexChips[j];
                var meta = ch.querySelector('.cnm-wp-flex-chip__meta');
                var metaTxt = meta ? meta.textContent : '';
                var bucketF = bucketFor(metaTxt, ch.textContent);
                totals[bucketF] += parseDurationText(metaTxt);
                blockCount++;
            }

            var grand = totals.physics + totals.chemistry + totals.maths + totals.revision;
            var hasBio = <?php echo $isNeet ? 'true' : 'false'; ?>;
            var thirdLabel = hasBio ? 'Biology' : 'Maths';

            if (grand === 0) {
                var emptySummary = 'No blocks scheduled in this week yet';
                if (summaryEl && summaryEl.textContent !== emptySummary) summaryEl.textContent = emptySummary;
                [segPhys, segChem, segMaths, segRev].forEach(function (el) {
                    if (el && el.style.width !== '0%') el.style.width = '0%';
                });
                var emptyLegend = '<span class="cnm-wp-mix-item">Add timed or flexible blocks to view subject balance.</span>';
                if (legendEl && legendEl.innerHTML !== emptyLegend) legendEl.innerHTML = emptyLegend;
            } else {
                var pPhys = Math.round((totals.physics / grand) * 100);
                var pChem = Math.round((totals.chemistry / grand) * 100);
                var pMath = Math.round((totals.maths / grand) * 100);
                var pRev = Math.max(0, 100 - pPhys - pChem - pMath);

                if (segPhys && segPhys.style.width !== pPhys + '%') segPhys.style.width = pPhys + '%';
                if (segChem && segChem.style.width !== pChem + '%') segChem.style.width = pChem + '%';
                if (segMaths && segMaths.style.width !== pMath + '%') segMaths.style.width = pMath + '%';
                if (segRev && segRev.style.width !== pRev + '%') segRev.style.width = pRev + '%';

                var hrs = (grand / 60).toFixed(1).replace(/\.0$/, '');
                var nextSummary = blockCount + (blockCount === 1 ? ' block' : ' blocks') + ' (' + hrs + 'h across week)';
                if (summaryEl && summaryEl.textContent !== nextSummary) {
                    summaryEl.textContent = nextSummary;
                }

                if (legendEl) {
                    var items = [
                        { name: 'Physics', pct: pPhys, color: '#38BDF8', mins: totals.physics },
                        { name: 'Chemistry', pct: pChem, color: '#10B981', mins: totals.chemistry },
                        { name: thirdLabel, pct: pMath, color: '#A78BFA', mins: totals.maths },
                        { name: 'Revision / General', pct: pRev, color: '#D4AF37', mins: totals.revision }
                    ];
                    var html = '';
                    for (var k = 0; k < items.length; k++) {
                        if (items[k].mins <= 0) continue;
                        html += '<span class="cnm-wp-mix-item">' +
                            '<span class="cnm-wp-mix-dot" style="background:' + items[k].color + ';"></span>' +
                            '<span>' + items[k].name + ' ' + items[k].pct + '%</span>' +
                        '</span>';
                    }
                    if (legendEl.innerHTML !== html) {
                        legendEl.innerHTML = html;
                    }
                }
            }

            if (badgeEl) {
                var fillEl = document.getElementById('cnmWpAllocationBarFill');
                var ratioRaw = fillEl ? fillEl.getAttribute('data-ratio-pct') : '';
                var isOver = fillEl ? fillEl.classList.contains('is-overallocated') : false;
                var nextZone = 'flow';
                var nextBadgeHtml = '';
                if (!ratioRaw && !isOver) {
                    nextZone = 'unset';
                    nextBadgeHtml = '&#9898; Set study budget for load guard';
                } else {
                    var ratio = parseFloat(ratioRaw || '0');
                    if (isOver || ratio > 100) {
                        nextZone = 'burnout';
                        nextBadgeHtml = '&#128308; Burnout Risk &mdash; Trim 1-2 Blocks';
                    } else if (ratio > 85) {
                        nextZone = 'high';
                        nextBadgeHtml = '&#128993; High Load (' + Math.round(ratio) + '%)';
                    } else {
                        nextZone = 'flow';
                        nextBadgeHtml = '&#128994; Sustainable Flow (' + Math.round(ratio) + '%)';
                    }
                }
                if (badgeEl.getAttribute('data-zone') !== nextZone) badgeEl.setAttribute('data-zone', nextZone);
                if (badgeEl.innerHTML !== nextBadgeHtml) badgeEl.innerHTML = nextBadgeHtml;
            }
        } finally {
            observeBalanceSources();
            isComputingBalance = false;
        }
    }

    obs = new MutationObserver(computeWeekBalance);
    observeBalanceSources();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', computeWeekBalance);
    }
    setTimeout(computeWeekBalance, 60);
    setTimeout(computeWeekBalance, 400);
})();
</script>
</body>
</html>
