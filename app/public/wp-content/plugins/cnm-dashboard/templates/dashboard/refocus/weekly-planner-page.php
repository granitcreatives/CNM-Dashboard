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
                    <h1 id="cnmWpRestrictedHeading" class="cnm-mb-2 cnm-fs-3xl">REFOCUS Entitlement Required</h1>
                    <p class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($planner_envelope['error_message'] ?? 'Weekly Power Planner requires an active REFOCUS program entitlement.')); ?>
                    </p>
                    <a class="cnm-wp-btn cnm-wp-btn--gold" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                        Return to My workspace
                    </a>
                
                <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-mt-3">
                    <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                        <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                </div>
</section>

            <?php elseif ($status === 'unavailable' || empty($vm)): ?>
                <section class="cnm-wp-state-card" id="cnmWpUnavailableCard" aria-labelledby="cnmWpUnavailableHeading">
                    <h1 id="cnmWpUnavailableHeading" class="cnm-mb-2 cnm-fs-3xl">Weekly Power Planner Temporarily Unavailable</h1>
                    <p class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($planner_envelope['error_message'] ?? 'Your Weekly Power Planner could not be loaded right now. Your saved schedule is untouched.')); ?>
                    </p>
                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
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
                    <span class="cnm-fs-sm cnm-fw-extrabold cnm-tracking-wider cnm-uppercase cnm-text-muted">Subject Balance:</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="physics" id="cnmWpBalPhysics">Physics</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="chemistry" id="cnmWpBalChemistry">Chemistry</span>
                    <span class="cnm-subject-balance-pill" data-balance-subject="<?php echo esc_attr(strtolower($wpThirdSubj)); ?>" id="cnmWpBalThird"><?php echo esc_html($wpThirdSubj); ?></span>
                </div>
                

                <!-- 2. Alerts: Failed-Save Recovery, Failed-Drag Move Recovery, Concurrent 409 Conflict & Undo Toast -->
                <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpRecoveryBanner" role="alert" hidden>
                    <div>
                        <strong id="cnmWpRecoveryTitle">Changes could not be saved</strong>
                        <div id="cnmWpRecoveryDetail" class="cnm-fs-md cnm-mt-1">Your unsaved edits are preserved locally.</div>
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
                        <div id="cnmWpUnsavedMoveDetail" class="cnm-fs-md cnm-mt-1"></div>
                    </div>
                    <div class="cnm-wp-banner__actions">
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpRetryMoveBtn">Retry move</button>
                        <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDiscardMoveBtn">Dismiss</button>
                    </div>
                </div>

                <div class="cnm-wp-banner cnm-wp-banner--conflict" id="cnmWpConflictBanner" role="alert" hidden>
                    <div>
                        <strong>Schedule updated in another session</strong>
                        <div id="cnmWpConflictDetail" class="cnm-fs-md cnm-mt-1">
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
                                    <span class="cnm-text-gold-strong cnm-u-font-semi"><?php echo esc_html((string) $allocCap['untimed_note']); ?></span>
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
                                    <span class="cnm-wp-cap-metric__name cnm-text-error" id="cnmWpCapUnallocName">Over study budget</span>
                                <?php else: ?>
                                    <span class="cnm-wp-cap-metric__val" id="cnmWpCapUnallocVal"><?php echo esc_html((string) ($unallocCap['label'] ?? '—')); ?></span>
                                    <span class="cnm-wp-cap-metric__name" id="cnmWpCapUnallocName">Unallocated time</span>
                                <?php endif; ?>
                            </div>
                            <div class="cnm-wp-cap-buffer-row">
                                <span class="cnm-wp-cap-metric__sub">
                                    Buffer reserved: <strong id="cnmWpCapBufferVal" class="cnm-text-primary"><?php echo esc_html((string) ($bufferCap['label'] ?? '0h')); ?></strong>
                                </span>
                                <?php if ($canEdit): ?>
                                    <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle cnm-pad-chip cnm-fs-sm" id="cnmWpReserveBufferBtn">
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
                                <span class="cnm-wp-cap-metric__val cnm-fs-lg" id="cnmWpCapRecordedVal">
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
                <section class="cnm-wp-balance-strip" id="cnmWpBalanceStrip" data-is-neet="<?php echo $isNeet ? '1' : '0'; ?>" aria-label="Subject distribution and burnout guard">
                    <div class="cnm-wp-balance-head">
                        <div class="cnm-wp-balance-title-wrap">
                            <span class="cnm-wp-balance-eyebrow">Subject Mix &amp; Burnout Guard</span>
                            <span class="cnm-wp-balance-summary" id="cnmWpBalanceSummary">Analyzing scheduled week blocks&hellip;</span>
                        </div>
                        <span class="cnm-wp-burnout-badge" id="cnmWpBurnoutBadge" data-zone="flow">&#128994; Sustainable Flow</span>
                    </div>
                    <div class="cnm-wp-mix-bar" id="cnmWpMixBar" role="img" aria-label="Subject mix percentages">
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--physics cnm-w-0" id="cnmWpMixPhys"></div>
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--chemistry cnm-w-0" id="cnmWpMixChem"></div>
                        <div class="cnm-wp-mix-seg <?php echo $isNeet ? 'cnm-wp-mix-seg--biology' : 'cnm-wp-mix-seg--maths'; ?> cnm-w-0" id="cnmWpMixMaths"></div>
                        <div class="cnm-wp-mix-seg cnm-wp-mix-seg--revision cnm-w-0" id="cnmWpMixRev"></div>
                    </div>
                    <div class="cnm-wp-mix-legend" id="cnmWpMixLegend"></div>
                </section>

                <!-- 4. Unfinished Work from Earlier Days (No Automatic Rollover — Deliberate Rescheduling Only) -->
                <section class="cnm-wp-banner cnm-wp-banner--unfinished"
                         id="cnmWpUnfinishedSection"
                         aria-label="Unfinished work from earlier days"
                         <?php echo empty($unfinishedTasks) ? 'hidden' : ''; ?>>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-items-baseline cnm-gap-2 cnm-u-flex-wrap">
                        <div>
                            <strong class="cnm-text-gold">Unfinished work from earlier days (<span id="cnmWpUnfinishedCount"><?php echo count($unfinishedTasks); ?></span>)</strong>
                            <span class="cnm-fs-md cnm-text-muted cnm-ml-2">
                                Kept on its original date without automatic rollover. Reschedule deliberately when ready.
                            </span>
                        </div>
                    </div>
                    <div class="cnm-wp-unfinished-list" id="cnmWpUnfinishedList">
                        <?php foreach ($unfinishedTasks as $ufTask): ?>
                            <div class="cnm-wp-unfinished-item" data-unfinished-task-id="<?php echo esc_attr((string) $ufTask['id']); ?>">
                                <div>
                                    <strong><?php echo esc_html((string) $ufTask['title']); ?></strong>
                                    <span class="cnm-fs-sm cnm-text-muted cnm-ml-2">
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

                <?php require __DIR__ . '/partials/weekly-planner-workspace.php'; ?>

                <?php require __DIR__ . '/partials/weekly-planner-drawers.php'; ?>

                <script type="application/json" id="cnmWpInitialData"><?php echo wp_json_encode($vm, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?></script>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php cnm_enqueue_print_script('js/refocus-weekly-planner.js', 'cnm-refocus-weekly-planner', [], true); ?>
<?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
</body>
</html>
