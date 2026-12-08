<?php
/**
 * Template: REFOCUS Mock Autopsy v1
 *
 * Route: /dashboard/refocus/mock-autopsy
 * Connected Stores:
 * - Authoritative assessment evidence (read-only): wp_cnm_checkpoint_attempts, wp_cnm_practice_question_engagements, wp_cnm_test_scores
 * - Reflection & classifications: wp_cnm_mock_autopsies, wp_cnm_mock_autopsy_items
 * - Canonical planner follow-through: wp_cnm_universal_tool_states (tool_type = 'power_planner', instance_key = 'default')
 * - Spaced revision & reassessment: wp_cnm_review_items, wp_cnm_practice_reassessments
 *
 * Variables injected by RefocusMockAutopsyController:
 * @var array<string, mixed> $autopsy_envelope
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
$maCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-mock-autopsy.css';
$maCssVer = is_file($maCssDiskPath) ? (string) filemtime($maCssDiskPath) : '1.0.0';
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$maJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-mock-autopsy.js';
$maJsVer = is_file($maJsDiskPath) ? (string) filemtime($maJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$maCssUrl = add_query_arg('ver', $maCssVer, plugins_url('assets/css/refocus-mock-autopsy.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$maJsUrl = add_query_arg('ver', $maJsVer, plugins_url('assets/js/refocus-mock-autopsy.js', $pluginMainFile));

$status = (string) ($autopsy_envelope['status'] ?? 'ok');
$canEdit = !empty($autopsy_envelope['can_edit']);
$student = is_array($autopsy_envelope['student'] ?? null) ? $autopsy_envelope['student'] : [];
$studentId = (int) ($student['id'] ?? 0);
$studentName = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView = !empty($student['is_parent_view']);

$navigation = is_array($autopsy_envelope['navigation'] ?? null) ? $autopsy_envelope['navigation'] : [];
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

$homeView = is_array($autopsy_envelope['home_view'] ?? null) ? $autopsy_envelope['home_view'] : null;
$initialWorkspace = is_array($autopsy_envelope['initial_workspace'] ?? null) ? $autopsy_envelope['initial_workspace'] : null;
$attemptError = is_array($autopsy_envelope['attempt_error'] ?? null) ? $autopsy_envelope['attempt_error'] : null;

$mockAutopsyBaseUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/mock-autopsy'))
    : site_url('/dashboard/refocus/mock-autopsy');
$dailyMissionsUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/daily-missions'))
    : site_url('/dashboard/refocus/daily-missions');
$weeklyPlannerUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/weekly-planner'))
    : site_url('/dashboard/refocus/weekly-planner');

$currentLoginReturnUrl = site_url('/dashboard/refocus/mock-autopsy');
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
    'status'            => $status,
    'can_edit'          => $canEdit,
    'is_parent_view'    => $isParentView,
    'student_id'        => $studentId,
    'base_page_url'     => $mockAutopsyBaseUrl,
    'daily_missions_url'=> $dailyMissionsUrl,
    'weekly_planner_url'=> $weeklyPlannerUrl,
    'rest_base_url'     => $rest_base_url,
    'rest_nonce'        => $rest_nonce,
    'login_url'         => wp_login_url($currentLoginReturnUrl),
    'home_view'         => $homeView,
    'initial_workspace' => $initialWorkspace,
    'attempt_error'     => $attemptError,
];
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS · Mock Autopsy — CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-mock-autopsy.css', 'cnm-refocus-mock-autopsy'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmMaMainContent">Skip to Mock Autopsy</a>

<div class="cnm-rh-shell"
     id="cnmMaShell"
     data-autopsy-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-base-page-url="<?php echo esc_url($mockAutopsyBaseUrl); ?>"
     data-login-url="<?php echo esc_url(wp_login_url($currentLoginReturnUrl)); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'mock_autopsy';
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

        <main class="cnm-ma-main" id="cnmMaMainContent">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-ma-state-card cnm-ma-restricted-card" id="cnmMaRestrictedCard" role="alert">
                    <span class="cnm-ma-kicker">REFOCUS · Access Required</span>
                    <h1>Mock Autopsy</h1>
                    <p><?php echo esc_html((string) ($autopsy_envelope['error_message'] ?? 'Active REFOCUS entitlement is required.')); ?></p>
                    <div class="cnm-ma-state-actions">
                        <a class="cnm-ma-btn cnm-ma-btn-gold" href="<?php echo esc_url(site_url('/dashboard#programs')); ?>">View Programs</a>
                    
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                    <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                        <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                </div>
</div>
                </section>
            <?php elseif ($status === 'unavailable' || $homeView === null): ?>
                <section class="cnm-ma-state-card cnm-ma-unavailable-card" id="cnmMaUnavailableCard" role="alert">
                    <span class="cnm-ma-kicker">REFOCUS · Service Unavailable</span>
                    <h1>Mock Autopsy is temporarily unavailable</h1>
                    <p><?php echo esc_html((string) ($autopsy_envelope['error_message'] ?? 'Could not load Mock Autopsy right now. Your completed test attempts and saved reviews are untouched.')); ?></p>
                    <div class="cnm-ma-state-actions">
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaReloadUnavailableBtn" onclick="window.location.reload();">Retry loading</button>
                        <a class="cnm-ma-btn cnm-ma-btn-outline" href="<?php echo esc_url($dailyMissionsUrl); ?>">&larr; Daily Missions</a>
                    </div>
                </section>
            <?php else: ?>
                <!-- Top Utility Bar (Parent Read-Only Pill + Save/Connection State Pill) -->
                <div class="cnm-ma-utility-bar" id="cnmMaUtilityBar">
                    <div class="cnm-ma-utility-left">
                        <button type="button" class="cnm-ma-back-all-link" id="cnmMaBackAllTestsBtn" hidden>
                            <span aria-hidden="true">&lsaquo;</span>
                            <span>All tests</span>
                        </button>
                        <span class="cnm-ma-kicker" id="cnmMaHomeKicker">REFOCUS / Review &amp; Improve</span>
                        <?php if ($isParentView): ?>
                            <span class="cnm-ma-parent-pill" id="cnmMaParentReadOnlyBadge">Read-only parent view · Private notes &amp; doubts hidden</span>
                        <?php endif; ?>
                    </div>
                    <div class="cnm-ma-utility-right">
                        <div class="cnm-ma-save-pill" id="cnmMaSaveStateBadge" data-state="saved" role="status" aria-live="polite">
                            <span class="cnm-ma-save-dot" aria-hidden="true"></span>
                            <span id="cnmMaSaveStateText">Saved</span>
                        </div>
                    </div>
                </div>

                <!-- Global Recovery / Pending Save / Session Expiry / Conflict Banners -->
                <div id="cnmMaRecoveryBanner" class="cnm-ma-banner cnm-ma-banner-warn" hidden role="status" aria-live="polite">
                    <div class="cnm-ma-banner-head">
                        <strong id="cnmMaRecoveryTitle">Recovery draft available</strong>
                        <span class="cnm-ma-pill cnm-ma-pill-amber" id="cnmMaRecoveryPill">Saved on this device</span>
                    </div>
                    <p id="cnmMaRecoveryBody">An unfinished Mock Autopsy draft or retryable action was preserved in this browser.</p>
                    <div class="cnm-ma-banner-actions">
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-sm" id="cnmMaRecoveryResumeBtn">Resume &amp; retry</button>
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" id="cnmMaRecoveryDiscardBtn">Discard local draft</button>
                        <a class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-sm" id="cnmMaReauthLink" href="<?php echo esc_url(wp_login_url($currentLoginReturnUrl)); ?>" hidden>Sign in again</a>
                    </div>
                </div>

                <div id="cnmMaConflictBanner" class="cnm-ma-banner cnm-ma-banner-conflict" hidden role="alert">
                    <div class="cnm-ma-banner-head">
                        <strong id="cnmMaConflictTitle">Update conflict detected</strong>
                        <span class="cnm-ma-pill cnm-ma-pill-red" id="cnmMaConflictCodePill">Conflict</span>
                    </div>
                    <p id="cnmMaConflictBody"></p>
                    <div id="cnmMaConflictComparison" class="cnm-ma-conflict-comparison" hidden></div>
                    <div class="cnm-ma-banner-actions" id="cnmMaConflictActions">
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-sm" id="cnmMaConflictRefreshBtn">Review refreshed state</button>
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" id="cnmMaConflictNewActionBtn" hidden>Save my newer edits as a new update</button>
                    </div>
                </div>

                <div id="cnmMaGlobalToast" class="cnm-ma-banner cnm-ma-banner-ok" hidden role="status" aria-live="polite">
                    <div class="cnm-ma-banner-head">
                        <strong id="cnmMaGlobalToastText">Review saved</strong>
                    </div>
                </div>

                <!-- Specific Attempt Error Card (404 / 403 / 400) -->
                <section id="cnmMaAttemptErrorCard" class="cnm-ma-state-card" <?php echo $attemptError === null ? 'hidden' : ''; ?> role="alert">
                    <span class="cnm-ma-kicker">Mock Autopsy · Cannot Open Test</span>
                    <h2 id="cnmMaAttemptErrorHeading">Unable to open requested test attempt</h2>
                    <p id="cnmMaAttemptErrorText"><?php echo esc_html((string) ($attemptError['message'] ?? '')); ?></p>
                    <div class="cnm-ma-state-actions">
                        <button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaErrorBackHomeBtn">&larr; Back to eligible tests</button>
                    </div>
                </section>

                <?php
                $eligibleTests = is_array($homeView['eligible_tests'] ?? null) ? $homeView['eligible_tests'] : [];
                $maLogged = 0;
                $maTagged = 0;
                $maScheduled = 0;
                $maReassessed = 0;
                foreach ($eligibleTests as $et) {
                    if (!is_array($et)) continue;
                    $maLogged += (int) ($et['incorrect_count'] ?? 0);
                    $maTagged += (int) ($et['reviewed_questions_count'] ?? 0);
                    $ft = is_array($et['follow_through'] ?? null) ? $et['follow_through'] : [];
                    $maScheduled += (int) ($ft['scheduled_count'] ?? ($ft['tasks_created_count'] ?? 0));
                    $maReassessed += (int) ($ft['reassessed_count'] ?? ($ft['reassessed_passed_count'] ?? 0));
                }
                if ($initialWorkspace !== null && $maLogged === 0) {
                    $attWs = is_array($initialWorkspace['attempt'] ?? null) ? $initialWorkspace['attempt'] : [];
                    $autWs = is_array($initialWorkspace['autopsy'] ?? null) ? $initialWorkspace['autopsy'] : [];
                    $maLogged = (int) ($attWs['incorrect_count'] ?? 0);
                    $maTagged = (int) ($autWs['reviewed_questions_count'] ?? 0);
                }
                ?>

                <?php if (!$isParentView): ?>
                    <!-- 2-Minute Quick Triage Micro-Entry Card -->
                    <section class="cnm-micro-entry-card" id="cnmAutopsyQuickTriageCard" aria-labelledby="cnmAutopsyQuickTriageTitle">
                        <div class="cnm-micro-entry-head">
                            <div>
                                <span class="cnm-ma-kicker">2-MINUTE MICRO-ENTRY &middot; START WITH JUST 1 SLIP</span>
                                <h2 class="cnm-micro-entry-title" id="cnmAutopsyQuickTriageTitle">2-Minute Quick Triage &middot; Start With Just 1 Mistake</h2>
                            </div>
                            <button type="button"
                                    class="cnm-ma-btn cnm-ma-btn-gold"
                                    id="cnmAutopsyStartQuickTriageBtn"
                                    style="min-height: 44px; white-space: nowrap;"
                                    onclick="(function(){ var t = document.querySelector('#cnmMaMainContent .cnm-ma-test-card button, #cnmMaMainContent .cnm-ma-question-card, #cnmMaWorkspaceRoot, #cnmMaHomeView'); if (t) { t.scrollIntoView({ behavior: 'smooth', block: 'start' }); if (typeof t.focus === 'function') { t.focus(); } } })();">
                                Start 2-Min Triage &rarr;
                            </button>
                        </div>
                        <div class="cnm-step-eta-row" aria-label="Estimated time per step">
                            <span class="cnm-step-eta-pill">Step 1 &middot; ~60s</span>
                            <span class="cnm-step-eta-pill">Step 2 &middot; ~90s</span>
                            <span class="cnm-step-eta-pill">Step 3 &middot; ~30s</span>
                        </div>
                    </section>
                <?php endif; ?>
                <!-- Wave 2: Marks-Recovery Conversion Funnel Strip -->
                <section class="cnm-w2-hud-card" id="cnmMaRecoveryFunnel" aria-label="Marks-recovery conversion funnel">
                    <div class="cnm-w2-hud-head">
                        <div>
                            <div class="cnm-w2-eyebrow">Marks-Recovery Conversion Funnel</div>
                            <h2 class="cnm-w2-title">Turn test slips into scheduled practice &amp; verified reassessment</h2>
                        </div>
                        <span class="cnm-w2-pill cnm-w2-pill--gold" id="cnmMaFunnelBadge">
                            <?php echo esc_html(count($eligibleTests) > 0 ? (count($eligibleTests) . ' eligible tests tracked') : 'Recorded Tests'); ?>
                        </span>
                    </div>
                    <div class="cnm-ma-funnel-grid">
                        <div class="cnm-ma-funnel-stage">
                            <div class="cnm-ma-funnel-stage__kicker">1. Mistakes Logged</div>
                            <div class="cnm-ma-funnel-stage__val" id="cnmMaFunnelLogged"><?php echo esc_html((string) $maLogged); ?></div>
                            <div class="cnm-ma-funnel-stage__sub">Incorrect items observed</div>
                        </div>
                        <div class="cnm-ma-funnel-stage">
                            <div class="cnm-ma-funnel-stage__kicker">2. Root-Cause Tagged</div>
                            <div class="cnm-ma-funnel-stage__val" id="cnmMaFunnelTagged"><?php echo esc_html((string) $maTagged); ?></div>
                            <div class="cnm-ma-funnel-stage__sub">Questions/causes diagnosed</div>
                        </div>
                        <div class="cnm-ma-funnel-stage">
                            <div class="cnm-ma-funnel-stage__kicker">3. Scheduled in Planner</div>
                            <div class="cnm-ma-funnel-stage__val" id="cnmMaFunnelScheduled"><?php echo esc_html((string) $maScheduled); ?></div>
                            <div class="cnm-ma-funnel-stage__sub">Committed follow-up blocks</div>
                        </div>
                        <div class="cnm-ma-funnel-stage">
                            <div class="cnm-ma-funnel-stage__kicker">4. Reassessed</div>
                            <div class="cnm-ma-funnel-stage__val" id="cnmMaFunnelReassessed"><?php echo esc_html((string) $maReassessed); ?></div>
                            <div class="cnm-ma-funnel-stage__sub">Verified follow-through</div>
                        </div>
                    </div>
                    <div class="cnm-ma-cause-pills" id="cnmMaFunnelCauses">
                        <span class="cnm-w2-pill">Concept gap</span>
                        <span class="cnm-w2-pill">Silly / calculation slip</span>
                        <span class="cnm-w2-pill">Time pressure</span>
                        <span class="cnm-w2-pill">Formula / memory recall</span>
                    </div>
                </section>

                <!-- VIEW A: Mock Autopsy Home (Eligible Completed Tests) -->
                <section id="cnmMaHomeView" class="cnm-ma-view" <?php echo ($initialWorkspace !== null || $attemptError !== null) ? 'hidden' : ''; ?>>
                    <header class="cnm-ma-home-header">
                        <div>
                            <h1 class="cnm-ma-page-title">Mock Autopsy</h1>
                            <p class="cnm-ma-page-subtitle">Understand what happened in a completed test, identify recurring error causes, and schedule targeted follow-through in your study plan.</p>
                        </div>
                        <div class="cnm-ma-home-links">
                            <a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="<?php echo esc_url($dailyMissionsUrl); ?>">Daily Missions</a>
                            <a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="<?php echo esc_url($weeklyPlannerUrl); ?>">Weekly Planner</a>
                        </div>
                    </header>

                    <div id="cnmMaHomeSummaryRow" class="cnm-ma-home-summary-grid" aria-label="Mock Autopsy overview"></div>
                    <div id="cnmMaHomeListWrap" class="cnm-ma-home-list"></div>
                </section>

                <!-- VIEW B: 3-Step Analysis Workspace -->
                <section id="cnmMaWorkspaceView" class="cnm-ma-view" <?php echo $initialWorkspace === null ? 'hidden' : ''; ?>>
                    <!-- Authoritative Test Header Summary Card -->
                    <div class="cnm-ma-test-header-card" id="cnmMaTestHeaderCard">
                        <div class="cnm-ma-test-title-row">
                            <div class="cnm-ma-test-title-wrap">
                                <div class="cnm-ma-test-badges" id="cnmMaTestBadges"></div>
                                <h1 class="cnm-ma-test-title" id="cnmMaTestTitle">Test Analysis</h1>
                                <div class="cnm-ma-test-meta-sub" id="cnmMaTestMetaSub"></div>
                            </div>
                            <div class="cnm-ma-test-score-block">
                                <span class="cnm-ma-score-main" id="cnmMaScoreObtained">0</span>
                                <span class="cnm-ma-score-max" id="cnmMaScoreMax">/ 0</span>
                            </div>
                        </div>

                        <div class="cnm-ma-mobile-step-meta" id="cnmMaMobileStepMeta"></div>

                        <div class="cnm-ma-stats-strip" id="cnmMaStatsStrip" aria-label="Test statistics"></div>
                    </div>

                    <!-- 3-Step Flow Stepper -->
                    <nav class="cnm-ma-stepper" id="cnmMaStepper" aria-label="Mock Autopsy steps">
                        <button type="button" class="cnm-ma-step-btn is-active" data-step="1" id="cnmMaStepBtn1">
                            <span class="cnm-ma-step-num">1</span>
                            <span class="cnm-ma-step-label">Review questions</span>
                        </button>
                        <span class="cnm-ma-step-line" aria-hidden="true"></span>
                        <button type="button" class="cnm-ma-step-btn" data-step="2" id="cnmMaStepBtn2">
                            <span class="cnm-ma-step-num">2</span>
                            <span class="cnm-ma-step-label">Find patterns</span>
                        </button>
                        <span class="cnm-ma-step-line" aria-hidden="true"></span>
                        <button type="button" class="cnm-ma-step-btn" data-step="3" id="cnmMaStepBtn3">
                            <span class="cnm-ma-step-num">3</span>
                            <span class="cnm-ma-step-label">Choose actions</span>
                        </button>
                    </nav>

                    <!-- STEP 1: Review the test (Questions list + Contextual Question Detail) -->
                    <div id="cnmMaStep1Panel" class="cnm-ma-step-panel">
                        <!-- Question List Card -->
                        <div class="cnm-ma-card" id="cnmMaQuestionListCard">
                            <div class="cnm-ma-card-head">
                                <h2 class="cnm-ma-card-title" id="cnmMaStep1Heading">Review questions</h2>
                                <span class="cnm-ma-subtle-note" id="cnmMaStep1SubtleNote"></span>
                            </div>

                            <!-- Aggregate-only data limitation notice (shown ONLY for aggregate manual test logs) -->
                            <div id="cnmMaAggregateLimitationWrap" hidden></div>

                            <!-- Question Filters (shown for question-level REINFORCE / checkpoint attempts) -->
                            <div id="cnmMaFiltersWrap" class="cnm-ma-filters-wrap">
                                <div class="cnm-ma-filter-pills" id="cnmMaOutcomeFilterPills" role="group" aria-label="Filter questions by result"></div>
                                <div class="cnm-ma-secondary-filters">
                                    <label class="cnm-ma-filter-select-wrap">
                                        <span class="screen-reader-text">Filter by difficulty</span>
                                        <select id="cnmMaDifficultyFilter" class="cnm-ma-select cnm-ma-select-compact" aria-label="Filter by difficulty">
                                            <option value="all">All difficulties</option>
                                        </select>
                                    </label>
                                    <label class="cnm-ma-filter-select-wrap">
                                        <span class="screen-reader-text">Filter by subject or topic</span>
                                        <select id="cnmMaTopicFilter" class="cnm-ma-select cnm-ma-select-compact" aria-label="Filter by subject or topic">
                                            <option value="all">All topics</option>
                                        </select>
                                    </label>
                                </div>
                            </div>

                            <!-- Desktop Table & Mobile Stacked Cards -->
                            <div id="cnmMaQuestionsDesktopTableWrap" class="cnm-ma-table-wrap" data-no-i18n="1"></div>
                            <div id="cnmMaQuestionsMobileListWrap" class="cnm-ma-mobile-q-list" data-no-i18n="1"></div>
                        </div>

                        <!-- Contextual Question Detail Card / Drawer -->
                        <div class="cnm-ma-detail-panel" id="cnmMaQuestionDetailPanel" data-no-i18n="1" hidden aria-live="polite"></div>

                        <div class="cnm-ma-step-footer" id="cnmMaStep1Footer">
                            <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-lg" id="cnmMaStep1ReturnLaterBtn">Return later</button>
                            <button type="button" class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-lg" id="cnmMaStep1ContinueBtn">Save &amp; continue</button>
                        </div>
                    </div>

                    <!-- STEP 2: Understand the errors (Find patterns) -->
                    <div id="cnmMaStep2Panel" class="cnm-ma-step-panel" hidden>
                        <div id="cnmMaStep2Content"></div>
                        <div class="cnm-ma-step-footer">
                            <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-lg" id="cnmMaStep2BackBtn">&larr; Review questions</button>
                            <button type="button" class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-lg" id="cnmMaStep2ContinueBtn">Save &amp; choose actions</button>
                        </div>
                    </div>

                    <!-- STEP 3: Choose corrections (Choose actions & Planner connection) -->
                    <div id="cnmMaStep3Panel" class="cnm-ma-step-panel" hidden>
                        <div id="cnmMaStep3Content"></div>
                        <div class="cnm-ma-step-footer cnm-ma-step-footer-3">
                            <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-lg" id="cnmMaStep3BackBtn">&larr; Find patterns</button>
                            <?php if ($canEdit): ?>
                                <button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-lg" id="cnmMaStep3SaveDraftBtn">Save draft</button>
                                <button type="button" class="cnm-ma-btn cnm-ma-btn-gold cnm-ma-btn-lg" id="cnmMaStep3ApplyBtn">Add selected to plan &amp; complete</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- VIEW C: Saved Analysis Detail (Separated Original Analysis vs Live Follow-Through) -->
                <section id="cnmMaSavedDetailView" class="cnm-ma-view" hidden>
                    <div id="cnmMaSavedDetailContent" data-no-i18n="1"></div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmMockAutopsyBootData" type="application/json"><?php echo wp_json_encode($bootPayload); ?></script>
<?php cnm_enqueue_print_script('js/refocus-mock-autopsy.js', 'cnm-refocus-mock-autopsy', [], true); ?>
<script>
(function () {
    'use strict';
    var funnel = document.getElementById('cnmMaRecoveryFunnel');
    if (!funnel) return;

    var causeBox = document.getElementById('cnmMaFunnelCauses');
    var statsStrip = document.getElementById('cnmMaStatsStrip');
    var step2Box = document.getElementById('cnmMaStep2Content');
    var loggedEl = document.getElementById('cnmMaFunnelLogged');
    var taggedEl = document.getElementById('cnmMaFunnelTagged');
    var isSyncing = false;
    var obs = null;

    function observeMaSources() {
        if (!obs) return;
        if (statsStrip) obs.observe(statsStrip, { childList: true, subtree: true });
        if (step2Box) obs.observe(step2Box, { childList: true, subtree: true });
    }

    function syncMaFunnel() {
        if (isSyncing) return;
        isSyncing = true;
        if (obs) obs.disconnect();
        try {
            var bootEl = document.getElementById('cnmMockAutopsyBootData');
            var causeCounts = {};
            if (bootEl) {
                try {
                    var payload = JSON.parse(bootEl.textContent || '{}');
                    var ws = payload.initial_workspace || null;
                    if (ws && Array.isArray(ws.questions)) {
                        ws.questions.forEach(function (q) {
                            if (q && q.primary_cause_label) {
                                causeCounts[q.primary_cause_label] = (causeCounts[q.primary_cause_label] || 0) + 1;
                            }
                        });
                    }
                } catch (e) {}
            }
            // Also scan live rendered cause pills in Step 1/2/Saved Detail if open
            var liveCauses = document.querySelectorAll('.cnm-ma-cause-row .cnm-ma-pill, #cnmMaStep2Content [data-cause-label]');
            for (var i = 0; i < liveCauses.length; i++) {
                var txt = (liveCauses[i].getAttribute('data-cause-label') || liveCauses[i].textContent || '').replace(/\(Self-reported\)/gi, '').trim();
                if (txt) causeCounts[txt] = (causeCounts[txt] || 0) + 1;
            }
            var keys = Object.keys(causeCounts);
            if (keys.length && causeBox) {
                var html = keys.slice(0, 6).map(function (k) {
                    return '<span class="cnm-w2-pill cnm-w2-pill--gold">' + k.replace(/</g, '&lt;') + ': ' + causeCounts[k] + '</span>';
                }).join('');
                if (causeBox.innerHTML !== html) causeBox.innerHTML = html;
            }

            if (statsStrip && loggedEl) {
                var redStat = statsStrip.querySelector('.cnm-ma-stat-big.is-red');
                if (redStat) {
                    var incTxt = (redStat.textContent || '').trim();
                    if (/^\d+$/.test(incTxt) && loggedEl.textContent !== incTxt) {
                        loggedEl.textContent = incTxt;
                    }
                }
            }
            var hEl = document.getElementById('cnmMaStep1Heading');
            if (hEl && taggedEl) {
                var m = (hEl.textContent || '').match(/\((\d+)\s+of\s+\d+\)/i);
                if (m && taggedEl.textContent !== m[1]) {
                    taggedEl.textContent = m[1];
                }
            }
        } finally {
            observeMaSources();
            isSyncing = false;
        }
    }

    obs = new MutationObserver(syncMaFunnel);
    observeMaSources();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncMaFunnel);
    }
    setTimeout(syncMaFunnel, 120);
})();
</script>
<?php
$maMicroRewardsDisk = dirname(__DIR__, 3) . '/assets/js/cnm-micro-rewards.js';
$maMicroRewardsVer  = is_file($maMicroRewardsDisk) ? (string) filemtime($maMicroRewardsDisk) : '1.0.0';
$maPluginMainFile   = dirname(__DIR__, 3) . '/cnm-dashboard.php';
$maMicroRewardsUrl  = add_query_arg('ver', $maMicroRewardsVer, plugins_url('assets/js/cnm-micro-rewards.js', $maPluginMainFile));
?>
<?php cnm_enqueue_print_script('js/cnm-micro-rewards.js', 'cnm-micro-rewards', [], true); ?>
</body>
</html>
