<?php
/**
 * Template: REFOCUS Home (Overview)
 *
 * Route: /dashboard/refocus
 * Scope: Standalone scoped REFOCUS Overview page (Navy-and-Gold REFOCUS Theme).
 *
 * Variables injected by RefocusHomeController:
 * @var array<string, mixed> $home
 * @var string               $rest_home_url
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
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));

$status = (string) ($home['status'] ?? 'ok');
$homeState = (string) ($home['home_state'] ?? '');
$student = is_array($home['student'] ?? null) ? $home['student'] : [];
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($home['navigation'] ?? null) ? $home['navigation'] : [];
$backWorkspace = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : ['label' => 'My workspace', 'url' => site_url('/dashboard#today')];
$overviewNav = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : ['label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => true, 'accessible' => true];
$navGroups = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')];

$mentorHeader = is_array($home['mentor_header'] ?? null) ? $home['mentor_header'] : null;
$hero = is_array($home['hero'] ?? null) ? $home['hero'] : [
    'eyebrow'  => 'REFOCUS · OVERVIEW',
    'heading'  => 'Make today count.',
    'subtitle' => 'One clear priority. A realistic plan. Your next step.',
];

$nextMission = is_array($home['next_mission'] ?? null) ? $home['next_mission'] : null;
$stateCard = is_array($home['state_card'] ?? null) ? $home['state_card'] : null;
$priorityExp = is_array($home['priority_explanation'] ?? null) ? $home['priority_explanation'] : null;
$weeklySummary = is_array($home['weekly_summary'] ?? null) ? $home['weekly_summary'] : null;
$guidance = is_array($home['guidance'] ?? null) ? $home['guidance'] : null;
$momentum = is_array($home['momentum'] ?? null) ? $home['momentum'] : null;

/**
 * Render inline SVG icon for program navigation items.
 */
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

/**
 * Render small subject accent badge only when subject_key is known.
 */
$renderSubjectBadge = static function (?string $subjectName, ?string $subjectKey, string $extraId = ''): string {
    $validKeys = ['physics', 'chemistry', 'mathematics', 'biology'];
    if ($subjectKey === null || !in_array($subjectKey, $validKeys, true) || trim((string) $subjectName) === '') {
        return '';
    }
    $idAttr = $extraId !== '' ? (' id="' . esc_attr($extraId) . '"') : '';
    return sprintf(
        '<span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--%s"%s data-subject-key="%s"><span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span><span>%s</span></span>',
        esc_attr($subjectKey),
        $idAttr,
        esc_attr($subjectKey),
        esc_html((string) $subjectName)
    );
};
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Overview — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
    <?php cnm_enqueue_print_style('css/refocus-pages.css', 'cnm-refocus-pages'); ?>
</head>
<body class="cnm-refocus-theme cnm-rf-standalone">
<a class="cnm-rh-skip-link" href="#cnmRhMainContent">Skip to REFOCUS Overview content</a>

<div class="cnm-rh-shell"
     id="cnmRhShell"
     data-home-status="<?php echo esc_attr($status); ?>"
     data-home-state="<?php echo esc_attr($homeState); ?>"
     data-rest-url="<?php echo esc_url($rest_home_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail / Accessible Mobile Drawer -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'overview';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">

        <!-- Mobile Header Bar -->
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

            <a class="cnm-rh-mobile-brand" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">
                <span class="cnm-rh-mobile-brand-mark">CNM</span>
                <span class="cnm-rh-mobile-brand-sub">REFOCUS</span>
            </a>

            <a class="cnm-rh-mobile-avatar-link"
               href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
               aria-label="<?php echo esc_attr($studentName . ' — Return to student workspace'); ?>">
                <?php echo esc_html($studentInitials); ?>
            </a>
        </header>

        <!-- Desktop Utility Bar -->
        <header class="cnm-rh-desktop-topbar">
            <nav class="cnm-rh-breadcrumb" aria-label="Breadcrumb">
                <a href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                    <?php echo esc_html((string) $backWorkspace['label']); ?>
                </a>
                <span aria-hidden="true">/</span>
                <strong>REFOCUS</strong>
            </nav>

            <div class="cnm-rh-topbar-actions">
                    <?php if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmRfPageLang ?? 'en', 'header'); } ?>
                <?php if ($status === 'ok' || $status === 'unavailable'): ?>
                    <button type="button" class="cnm-rh-refresh-btn" id="cnmRhRefreshBtn" aria-label="Refresh REFOCUS Overview">
                        <span>&#8635;</span>
                        <span>Refresh</span>
                    </button>
                <?php endif; ?>

                <?php if ($mentorHeader !== null): ?>
                    <a class="cnm-rh-mentor-link" href="<?php echo esc_url((string) $mentorHeader['url']); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                        <span><?php echo esc_html((string) $mentorHeader['label']); ?></span>
                    </a>
                <?php endif; ?>

                <a class="cnm-rh-top-avatar"
                   href="<?php echo esc_url((string) $backWorkspace['url']); ?>"
                   title="<?php echo esc_attr($studentName . ' — Student workspace'); ?>">
                    <span aria-hidden="true"><?php echo esc_html($studentInitials); ?></span><span class="cnm-sr-only"><?php echo esc_html($studentName . ' — Student workspace'); ?></span>
                </a>
            </div>
        </header>

        <main class="cnm-rh-main" id="cnmRhMainContent">
<?php if (empty($isParentView) && (!empty($is_trial_expired_readonly) || !empty($home['is_trial_expired_readonly']) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } ?>

            <!-- Hero Heading -->
            <div class="cnm-rh-hero">
                <div class="cnm-rh-eyebrow"><?php echo esc_html((string) ($hero['eyebrow'] ?? 'REFOCUS · OVERVIEW')); ?></div>
                <h1 id="cnmRhHeroHeading"><?php echo esc_html((string) ($hero['heading'] ?? 'Make today count.')); ?></h1>
                <?php if (!empty($hero['subtitle'])): ?>
                    <p id="cnmRhHeroSubtitle"><?php echo esc_html((string) $hero['subtitle']); ?></p>
                <?php endif; ?>
            </div>

            <!-- Distinct Loading & Non-Destructive Error Recovery Banner -->
            <div class="cnm-rh-status-banner" id="cnmRhStatusBanner" role="status" aria-live="polite">
                <span id="cnmRhStatusText"></span>
                <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary cnm-flex-none cnm-u-hidden" id="cnmRhBannerRetryBtn">
                    Try again
                </button>
            </div>

            <?php if ($status === 'restricted'): ?>
                <!-- Restricted / Entitlement Required State -->
                <section class="cnm-rh-card" id="cnmRhRestrictedCard" aria-labelledby="cnmRhRestrictedTitle">
                    <div class="cnm-rh-card-eyebrow">PROGRAM ACCESS</div>
                    <h2 class="cnm-rh-card-title" id="cnmRhRestrictedTitle">REFOCUS entitlement required</h2>
                    <p class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($home['error_message'] ?? 'Active REFOCUS program entitlement is required.')); ?>
                    </p>
                    <div class="cnm-rh-actions cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-items-center">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                        <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to My workspace &rarr;
                        </a>
                    </div>
                </section>

            <?php elseif ($status === 'unavailable'): ?>
                <!-- Distinct Data Unavailable / Error Recovery State (Never mimics empty / first visit) -->
                <section class="cnm-rh-card" id="cnmRhUnavailableCard" role="alert" aria-labelledby="cnmRhUnavailableTitle">
                    <div class="cnm-rh-card-eyebrow">DATA TEMPORARILY UNAVAILABLE</div>
                    <h2 class="cnm-rh-card-title" id="cnmRhUnavailableTitle">Unable to load your REFOCUS plan right now</h2>
                    <p id="cnmRhUnavailableMessage" class="cnm-mb-4 cnm-text-muted">
                        <?php echo esc_html((string) ($home['error_message'] ?? 'Your saved plan, ratings, and study records are preserved. Try reloading in a moment.')); ?>
                    </p>
                    <div class="cnm-rh-actions">
                        <button type="button" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmRhRetryBtn">
                            Try again
                        </button>
                        <a class="cnm-rh-btn cnm-rh-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            Return to My workspace
                        </a>
                    </div>
                </section>

            <?php else: ?>
                <?php
                $cmdNavUrls = [];
                foreach ($navGroups as $grp) {
                    if (!is_array($grp) || empty($grp['items']) || !is_array($grp['items'])) {
                        continue;
                    }
                    foreach ($grp['items'] as $navItem) {
                        if (!is_array($navItem)) {
                            continue;
                        }
                        $k = (string) ($navItem['key'] ?? '');
                        $u = (string) ($navItem['url'] ?? '');
                        $acc = array_key_exists('accessible', $navItem) ? !empty($navItem['accessible']) : true;
                        if ($k !== '' && $u !== '' && $acc) {
                            $cmdNavUrls[$k] = $u;
                        }
                    }
                }
                $studentArgId = isset($studentId) ? (int) $studentId : (int) get_current_user_id();
                $mkCmdUrl = static function (string $key, string $fallbackSlug) use ($cmdNavUrls, $isParentView, $studentArgId): string {
                    if (!empty($cmdNavUrls[$key])) {
                        return $cmdNavUrls[$key];
                    }
                    $base = site_url('/dashboard/refocus/' . $fallbackSlug);
                    return $isParentView ? add_query_arg('student_id', $studentArgId, $base) : $base;
                };
                $cmdFocusUrl = add_query_arg('return_to', 'overview', $mkCmdUrl('focus_blocks', 'focus-blocks'));
                $cmdMissionsUrl = $mkCmdUrl('daily_missions', 'daily-missions');
                $cmdPlannerUrl = $mkCmdUrl('weekly_planner', 'weekly-planner');
                $cmdAutopsyUrl = $mkCmdUrl('mock_autopsy', 'mock-autopsy');

                $hasPlanSummary = is_array($weeklySummary) && (($weeklySummary['mode'] ?? '') !== 'no_plan');
                $velHeadline = $hasPlanSummary && !empty($weeklySummary['planned_label']) && !empty($weeklySummary['available_label'])
                    ? sprintf('%s / %s planned this week', (string) $weeklySummary['planned_label'], (string) $weeklySummary['available_label'])
                    : 'Protect 1 clear deep-work block today';
                $velTodayBadge = $hasPlanSummary && !empty($weeklySummary['today_line'])
                    ? (string) $weeklySummary['today_line']
                    : (!empty($nextMission['title']) ? ('Next: ' . (string) $nextMission['title']) : 'Ready to launch');
                $velStreakBadge = is_array($momentum) && !empty($momentum['streak_label'])
                    ? (string) $momentum['streak_label']
                    : '';
                ?>
                <!-- Main Two-Column Grid (Mobile stacks: mission/setup -> priority -> weekly summary -> guidance -> momentum) -->
                <div class="cnm-rh-grid" id="cnmRhContentGrid">

                    <!-- LEFT COLUMN: Next Mission / Setup State + Priority Explanation -->
                    <div class="cnm-rh-col cnm-rh-col-left">

                        <?php if ($homeState === 'state_a_today_active' && $nextMission !== null): ?>
                            <!-- STATE A: Existing plan with incomplete work for today -->
                            <?php
                            $missionSubjKey = isset($nextMission['subject_key']) && is_string($nextMission['subject_key'])
                                ? $nextMission['subject_key']
                                : null;
                            $missionSubjName = isset($nextMission['subject']) ? (string) $nextMission['subject'] : '';
                            $missionDesc = (string) ($nextMission['source_descriptor'] ?? '');
                            if ($missionSubjKey !== null && $missionSubjName !== '' && stripos($missionDesc, $missionSubjName . ' · ') === 0) {
                                $missionDesc = trim(substr($missionDesc, strlen($missionSubjName . ' · ')));
                            }
                            ?>
                            <section class="cnm-rh-card"
                                     id="cnmRhNextMissionCard"
                                     data-canonical-task-id="<?php echo esc_attr((string) $nextMission['task_id']); ?>"
                                     data-task-source="<?php echo esc_attr((string) $nextMission['source']); ?>"
                                     aria-labelledby="cnmRhMissionTitle">
                                <div class="cnm-rh-mission-top-row">
                                    <div class="cnm-rh-card-eyebrow">YOUR NEXT MISSION</div>
                                    <?php echo $renderSubjectBadge($missionSubjName, $missionSubjKey, 'cnmRhMissionSubjectBadge'); ?>
                                </div>
                                <h2 class="cnm-rh-card-title" id="cnmRhMissionTitle"><?php echo esc_html((string) $nextMission['title']); ?></h2>
                                <p class="cnm-rh-program-line">
                                    <strong><?php echo esc_html((string) $nextMission['program_label']); ?></strong>
                                    <?php if ($missionDesc !== ''): ?>
                                        &middot;
                                        <?php echo esc_html($missionDesc); ?>
                                    <?php endif; ?>
                                </p>

                                <?php if (!empty($nextMission['has_duration']) && !empty($nextMission['duration_label'])): ?>
                                    <div class="cnm-rh-meta-row" id="cnmRhMissionDuration">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                                        </svg>
                                        <span><?php echo esc_html((string) $nextMission['duration_label']); ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($nextMission['has_completion_cond'])): ?>
                                    <div class="cnm-rh-done-box" id="cnmRhDoneMeansBox">
                                        <span class="cnm-rh-done-label">Done means:</span>
                                        <p class="cnm-rh-done-text"><?php echo esc_html((string) $nextMission['completion_criterion']); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($nextMission['access_notice'])): ?>
                                    <div class="cnm-rh-access-notice" id="cnmRhAccessNotice">
                                        <?php echo esc_html((string) $nextMission['access_notice']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php
                                $rhLogicalWhy = is_array($priorityExp ?? null) && !empty($priorityExp['headline'])
                                    ? (string) $priorityExp['headline']
                                    : 'Highest-priority task in your canonical study plan today.';
                                $rhEmotionalWhy = 'One bounded mission at a time — finish this single block and your plan moves forward.';
                                ?>
                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($nextMission['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary"
                                               id="cnmRhPrimaryMissionBtn"
                                               data-action-kind="<?php echo esc_attr((string) ($nextMission['primary_action']['kind'] ?? '')); ?>"
                                               href="<?php echo esc_url((string) $nextMission['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $nextMission['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($nextMission['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary"
                                               id="cnmRhSecondaryMissionBtn"
                                               data-action-kind="<?php echo esc_attr((string) ($nextMission['secondary_action']['kind'] ?? '')); ?>"
                                               href="<?php echo esc_url((string) $nextMission['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $nextMission['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($nextMission['view_today_missions'])): ?>
                                        <div class="cnm-rh-quiet-link-wrap">
                                            <a class="cnm-rh-quiet-link"
                                               id="cnmRhViewTodayMissionsLink"
                                               href="<?php echo esc_url((string) $nextMission['view_today_missions']['url']); ?>">
                                                <?php echo esc_html((string) $nextMission['view_today_missions']['label']); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </section>

                        <?php elseif ($homeState === 'state_b_first_visit' && $stateCard !== null): ?>
                            <!-- STATE B: First visit, no ratings and no plan -->
                            <section class="cnm-rh-card" id="cnmRhFirstVisitCard" aria-labelledby="cnmRhFirstVisitTitle">
                                <h2 class="cnm-rh-card-title" id="cnmRhFirstVisitTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>
                                <p class="cnm-mb-4 cnm-text-muted">
                                    <?php echo esc_html((string) $stateCard['copy']); ?>
                                </p>

                                <ol class="cnm-rh-steps">
                                    <?php foreach (($stateCard['steps'] ?? []) as $step): ?>
                                        <li class="cnm-rh-step">
                                            <div class="cnm-rh-step-left">
                                                <span class="cnm-rh-step-num"><?php echo esc_html((string) $step['number']); ?></span>
                                                <span class="cnm-rh-step-label"><?php echo esc_html((string) $step['label']); ?></span>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>

                                <?php if (!$isParentView && !empty($stateCard['primary_action'])): ?>
                                    <div class="cnm-rh-actions">
                                        <a class="cnm-rh-btn cnm-rh-btn-primary cnm-rh-btn-full"
                                           id="cnmRhFirstVisitCta"
                                           href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                            <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </a>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['secondary_copy'])): ?>
                                    <p class="cnm-rh-secondary-copy"><?php echo esc_html((string) $stateCard['secondary_copy']); ?></p>
                                <?php endif; ?>
                            </section>

                        <?php elseif ($homeState === 'state_c_setup_in_progress' && $stateCard !== null): ?>
                            <!-- STATE C: Setup in progress (Concise coverage + accessible counting disclosure) -->
                            <?php
                            $setupSubjName = (string) ($stateCard['focus_subject'] ?? 'Physics');
                            $setupSubjKey = isset($stateCard['focus_subject_key']) && is_string($stateCard['focus_subject_key'])
                                ? $stateCard['focus_subject_key']
                                : null;
                            $coverageText = !empty($stateCard['coverage_summary_text'])
                                ? (string) $stateCard['coverage_summary_text']
                                : ((int) ($stateCard['focus_fully_rated'] ?? 0) . ' of ' . (int) ($stateCard['focus_total_chapters'] ?? 0) . ' chapters fully rated');
                            $partFocus = (int) ($stateCard['focus_partially_rated'] ?? 0);
                            $partTotal = (int) ($stateCard['total_partially_rated'] ?? 0);
                            $shownPart = $partFocus > 0 ? $partFocus : $partTotal;
                            $partialText = !empty($stateCard['partial_summary_text'])
                                ? (string) $stateCard['partial_summary_text']
                                : ($shownPart > 0 ? sprintf('%d %s partially rated', $shownPart, $shownPart === 1 ? 'chapter' : 'chapters') : '');
                            ?>
                            <section class="cnm-rh-card" id="cnmRhSetupInProgressCard" aria-labelledby="cnmRhSetupTitle">
                                <h2 class="cnm-rh-card-title" id="cnmRhSetupTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>

                                <div class="cnm-rh-saved-pill">
                                    <span class="cnm-rh-saved-dot" aria-hidden="true">&#10003;</span>
                                    <span><?php echo esc_html((string) $stateCard['saved_badge']); ?></span>
                                </div>

                                <div class="cnm-rh-progress-block">
                                    <div class="cnm-rh-progress-head">
                                        <?php echo $renderSubjectBadge($setupSubjName, $setupSubjKey, 'cnmRhSetupSubjectBadge'); ?>
                                        <span class="cnm-rh-coverage-text" id="cnmRhSetupRatedCount"><?php echo esc_html($coverageText); ?></span>
                                    </div>
                                    <div class="cnm-rh-track"
                                         role="progressbar"
                                         aria-label="<?php echo esc_attr($setupSubjName . ': ' . $coverageText); ?>"
                                         aria-valuemin="0"
                                         aria-valuemax="<?php echo esc_attr((string) ((int) $stateCard['focus_total_chapters'])); ?>"
                                         aria-valuenow="<?php echo esc_attr((string) ((int) $stateCard['focus_fully_rated'])); ?>">
                                        <div class="cnm-rh-track-fill" style="width: <?php echo esc_attr((string) $stateCard['focus_progress_pct']); ?>%;"></div>
                                    </div>
                                    <?php if ($partialText !== ''): ?>
                                        <p class="cnm-rh-partial-note" id="cnmRhPartiallyRatedNote">
                                            <?php echo esc_html($partialText); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <ol class="cnm-rh-steps">
                                    <?php foreach (($stateCard['steps'] ?? []) as $step):
                                        $stepState = (string) ($step['state'] ?? 'pending');
                                        $stepClass = $stepState === 'active'
                                            ? 'is-active'
                                            : ($stepState === 'done' ? 'is-done' : 'is-pending-muted');
                                    ?>
                                        <li class="cnm-rh-step <?php echo esc_attr($stepClass); ?>">
                                            <div class="cnm-rh-step-left">
                                                <span class="cnm-rh-step-num"><?php echo $stepState === 'done' ? '&#10003;' : esc_html((string) $step['number']); ?></span>
                                                <span class="cnm-rh-step-label"><?php echo esc_html((string) $step['label']); ?></span>
                                            </div>
                                            <?php if (!empty($step['status_label'])): ?>
                                                <span class="cnm-rh-step-badge"><?php echo esc_html((string) $step['status_label']); ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>

                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($stateCard['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary cnm-rh-btn-full"
                                               id="cnmRhSetupResumePrimary"
                                               href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($stateCard['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary cnm-rh-btn-full"
                                               id="cnmRhSetupResumeSecondary"
                                               href="<?php echo esc_url((string) $stateCard['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['helper_note'])): ?>
                                    <p class="cnm-rh-helper-note" id="cnmRhSetupHelperNote"><?php echo esc_html((string) $stateCard['helper_note']); ?></p>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['rating_disclosure']) && is_array($stateCard['rating_disclosure'])): ?>
                                    <details class="cnm-rh-disclosure" id="cnmRhHowRatingsCounted">
                                        <summary>
                                            <span class="cnm-rh-disclosure-chevron" aria-hidden="true">&#9656;</span>
                                            <span><?php echo esc_html((string) ($stateCard['rating_disclosure']['summary_label'] ?? 'How ratings are counted')); ?></span>
                                        </summary>
                                        <div class="cnm-rh-disclosure-panel">
                                            <ul class="cnm-rh-disclosure-list">
                                                <?php foreach (($stateCard['rating_disclosure']['items'] ?? []) as $ruleLine): ?>
                                                    <li><?php echo esc_html((string) $ruleLine); ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </section>

                        <?php elseif (($homeState === 'state_d_no_mission_today' || $homeState === 'state_e_today_completed') && $stateCard !== null): ?>
                            <!-- STATE D (No mission scheduled today) or STATE E (All today's missions completed) -->
                            <section class="cnm-rh-card"
                                     id="<?php echo $homeState === 'state_e_today_completed' ? 'cnmRhTodayCompletedCard' : 'cnmRhNoMissionTodayCard'; ?>"
                                     aria-labelledby="cnmRhDayStatusTitle">
                                <div class="cnm-rh-card-eyebrow"><?php echo esc_html((string) ($stateCard['eyebrow'] ?? 'TODAY\'S SCHEDULE')); ?></div>
                                <h2 class="cnm-rh-card-title" id="cnmRhDayStatusTitle"><?php echo esc_html((string) $stateCard['heading']); ?></h2>
                                <p class="cnm-mb-3 cnm-text-muted">
                                    <?php echo esc_html((string) $stateCard['copy']); ?>
                                </p>

                                <?php if (!empty($stateCard['overdue_notice'])): ?>
                                    <div class="cnm-rh-done-box" id="cnmRhOverdueNotice">
                                        <span class="cnm-rh-done-label">Earlier unfinished tasks</span>
                                        <p class="cnm-rh-done-text"><?php echo esc_html((string) $stateCard['overdue_notice']); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($stateCard['self_reported_note'])): ?>
                                    <p class="cnm-mb-3 cnm-fs-base cnm-text-muted">
                                        <?php echo esc_html((string) $stateCard['self_reported_note']); ?>
                                    </p>
                                <?php endif; ?>

                                <?php if (!$isParentView): ?>
                                    <div class="cnm-rh-actions">
                                        <?php if (!empty($stateCard['primary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-primary"
                                               id="cnmRhStatePrimaryAction"
                                               href="<?php echo esc_url((string) $stateCard['primary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['primary_action']['label']); ?></span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($stateCard['secondary_action'])): ?>
                                            <a class="cnm-rh-btn cnm-rh-btn-secondary"
                                               id="cnmRhStateSecondaryAction"
                                               href="<?php echo esc_url((string) $stateCard['secondary_action']['url']); ?>">
                                                <span><?php echo esc_html((string) $stateCard['secondary_action']['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>

                        <?php require __DIR__ . '/partials/home-supporting-cards.php'; ?>

                    </div>
                </div>

                <?php require __DIR__ . '/partials/home-momentum-strip.php'; ?>

            <?php endif; ?>

        </main>
    </div>
</div>

<?php cnm_enqueue_print_script('js/refocus-pages.js', 'cnm-refocus-pages', [], true); ?>
</body>
</html>
