<?php
/**
 * Template: REFOCUS Weekly Review & Mentorship v1
 *
 * Route: /dashboard/refocus/weekly-review
 * Connected Stores:
 * - Weekly Review state & immutable completed snapshots: wp_cnm_weekly_reviews
 * - Canonical planner & task execution: wp_cnm_universal_tool_states (tool_type = 'power_planner', instance_key = 'default')
 * - Focus timer sessions: wp_cnm_focus_sessions
 * - Learning evidence: wp_cnm_checkpoint_attempts, wp_cnm_practice_events, wp_cnm_practice_reassessments, wp_cnm_mock_autopsies
 * - Topic readiness & wins: wp_cnm_universal_tool_states (rank_snapshot), wp_cnm_win_vault
 * - Optional Mentorship: wp_cnm_mentor_shared_reviews, wp_cnm_mentor_review_feedback
 *
 * Variables injected by RefocusWeeklyReviewController:
 * @var array<string, mixed> $review_envelope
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
$wrCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-weekly-review.css';
$wrCssVer = is_file($wrCssDiskPath) ? (string) filemtime($wrCssDiskPath) : '1.0.0';
$wrJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-weekly-review.js';
$wrJsVer = is_file($wrJsDiskPath) ? (string) filemtime($wrJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$wrCssUrl = add_query_arg('ver', $wrCssVer, plugins_url('assets/css/refocus-weekly-review.css', $pluginMainFile));
$wrJsUrl = add_query_arg('ver', $wrJsVer, plugins_url('assets/js/refocus-weekly-review.js', $pluginMainFile));

$status = (string) ($review_envelope['status'] ?? 'ok');
$canEdit = !empty($review_envelope['can_edit']);
$student = is_array($review_envelope['student'] ?? null) ? $review_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($review_envelope['navigation'] ?? null) ? $review_envelope['navigation'] : [];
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

$workspace = is_array($review_envelope['workspace'] ?? null) ? $review_envelope['workspace'] : null;

$weeklyReviewBaseUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-review'))
    : site_url('/dashboard/refocus/weekly-review');
$dailyMissionsUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
    : site_url('/dashboard/refocus/daily-missions');
$weeklyPlannerUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
    : site_url('/dashboard/refocus/weekly-planner');

$currentLoginReturnUrl = site_url('/dashboard/refocus/weekly-review');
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
        'strategy_lessons' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'strategy_sessions' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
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
    'base_page_url'      => $weeklyReviewBaseUrl,
    'daily_missions_url' => $dailyMissionsUrl,
    'weekly_planner_url' => $weeklyPlannerUrl,
    'rest_base_url'      => $rest_base_url,
    'rest_nonce'         => $rest_nonce,
    'login_url'          => wp_login_url($currentLoginReturnUrl),
    'workspace'          => $workspace,
];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS &middot; Weekly Review &amp; Mentorship &mdash; CNM Student Workspace</title>
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($wrCssUrl); ?>">
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmWrMainContent">Skip to Weekly Review</a>

<div class="cnm-rh-shell"
     id="cnmWrShell"
     data-review-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-base-page-url="<?php echo esc_url($weeklyReviewBaseUrl); ?>"
     data-login-url="<?php echo esc_url(wp_login_url($currentLoginReturnUrl)); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Strictly ONLY Weekly Review is active) -->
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
                            <?php $isActiveItem = (($item['key'] ?? '') === 'weekly_review'); ?>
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
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                </svg>
                <span>Menu</span>
            </button>
            <div class="cnm-rh-mobile-title">Weekly Review</div>
            <div class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($studentInitials); ?></div>
        </header>

        <main class="cnm-wr-main" id="cnmWrMainContent">
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-wr-state-card cnm-wr-state-restricted" id="cnmWrRestrictedCard" role="alert">
                    <div class="cnm-wr-eyebrow">PROGRAM ACCESS REQUIRED</div>
                    <h1 class="cnm-wr-page-title">Weekly Review &amp; Mentorship requires an active REFOCUS entitlement</h1>
                    <p class="cnm-wr-body-copy">
                        <?php echo esc_html((string) ($review_envelope['error_message'] ?? 'Active REFOCUS program entitlement is required to access Weekly Review.')); ?>
                    </p>
                    <div class="cnm-wr-state-actions">
                        <a class="cnm-wr-btn cnm-wr-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            &larr; Return to Workspace
                        </a>
                    </div>
                </section>
            <?php elseif ($status === 'unavailable' || $workspace === null): ?>
                <section class="cnm-wr-state-card cnm-wr-state-unavailable" id="cnmWrUnavailableCard" role="alert">
                    <div class="cnm-wr-eyebrow">TEMPORARY SERVICE INTERRUPTION</div>
                    <h1 class="cnm-wr-page-title">Weekly Review is temporarily unavailable</h1>
                    <p class="cnm-wr-body-copy" id="cnmWrUnavailableMsg">
                        <?php echo esc_html((string) ($review_envelope['error_message'] ?? 'Weekly Review data could not be loaded right now. Your study records, plans, and saved reviews are untouched.')); ?>
                    </p>
                    <div class="cnm-wr-state-actions">
                        <button type="button" class="cnm-wr-btn cnm-wr-btn-primary" id="cnmWrRetryLoadBtn">
                            Retry loading Weekly Review
                        </button>
                        <a class="cnm-wr-btn cnm-wr-btn-secondary" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                            Open Weekly Planner
                        </a>
                    </div>
                </section>
            <?php else: ?>
                <!-- Dynamic Weekly Review Workspace Root (hydrated immediately from $bootPayload) -->
                <div id="cnmWrAppRoot" class="cnm-wr-app-root"></div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmWrBootScript">
    window.CNM_WEEKLY_REVIEW_BOOT = <?php echo wp_json_encode($bootPayload); ?>;
</script>
<script src="<?php echo esc_url($wrJsUrl); ?>" defer></script>
</body>
</html>
