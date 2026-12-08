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
$zenCssDiskPath = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$wrJsDiskPath = dirname(__DIR__, 3) . '/assets/js/refocus-weekly-review.js';
$wrJsVer = is_file($wrJsDiskPath) ? (string) filemtime($wrJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$wrCssUrl = add_query_arg('ver', $wrCssVer, plugins_url('assets/css/refocus-weekly-review.css', $pluginMainFile));
$zenCssUrl = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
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
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS &middot; Weekly Review &amp; Mentorship &mdash; CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-weekly-review.css', 'cnm-refocus-weekly-review'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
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

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'weekly_review';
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
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                </svg>
                <span>Menu</span>
            </button>
            <div class="cnm-rh-mobile-title">Weekly Review</div>
            <div class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($studentInitials); ?></div>
        </header>

        <main class="cnm-wr-main" id="cnmWrMainContent">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-wr-state-card cnm-wr-state-restricted" id="cnmWrRestrictedCard" role="alert">
                    <div class="cnm-wr-eyebrow">PROGRAM ACCESS REQUIRED</div>
                    <h1 class="cnm-wr-page-title">Weekly Review &amp; Mentorship requires an active REFOCUS entitlement</h1>
                    <p class="cnm-wr-body-copy">
                        <?php echo esc_html((string) ($review_envelope['error_message'] ?? 'Active REFOCUS program entitlement is required to access Weekly Review.')); ?>
                    </p>
                    <div class="cnm-wr-state-actions" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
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
                <?php
                $wrEvidence = is_array($workspace['evidence_summary'] ?? null) ? $workspace['evidence_summary'] : (is_array($workspace['summary'] ?? null) ? $workspace['summary'] : []);
                $wrFocusMins = (int) ($wrEvidence['focus_minutes'] ?? $wrEvidence['logged_focus_minutes'] ?? 0);
                $wrMissionsDone = (int) ($wrEvidence['missions_completed'] ?? $wrEvidence['completed_missions'] ?? 0);
                $wrWinsCount = (int) ($wrEvidence['wins_count'] ?? $wrEvidence['win_vault_entries'] ?? 0);
                ?>
                <!-- Your Week's 3 Proofs of Effort -->
                <section class="cnm-proofs-effort-strip" id="cnmReviewProofsStrip" aria-label="Your week's 3 proofs of effort">
                    <div class="cnm-proof-effort-tile">
                        <span class="cnm-proof-effort-kicker">PROOF 1 &middot; DEEP FOCUS</span>
                        <strong class="cnm-proof-effort-val"><?php echo (int) $wrFocusMins; ?> min logged</strong>
                    </div>
                    <div class="cnm-proof-effort-tile">
                        <span class="cnm-proof-effort-kicker">PROOF 2 &middot; MISSIONS DONE</span>
                        <strong class="cnm-proof-effort-val"><?php echo (int) $wrMissionsDone; ?> completed</strong>
                    </div>
                    <div class="cnm-proof-effort-tile">
                        <span class="cnm-proof-effort-kicker">PROOF 3 &middot; WIN VAULT</span>
                        <strong class="cnm-proof-effort-val"><?php echo (int) $wrWinsCount; ?> recorded</strong>
                    </div>
                </section>

                <?php if (!$isParentView): ?>
                    <!-- 1-Tap Reflection Starter Chips & Step ETA Pills -->
                    <section class="cnm-micro-entry-card" id="cnmWeeklyReviewMicroBar" aria-label="Weekly review pacing and reflection starters" style="margin-bottom: 16px;">
                        <div class="cnm-step-eta-row" style="margin-top: 0;">
                            <span class="cnm-step-eta-pill">Step 1 &middot; ~60s</span>
                            <span class="cnm-step-eta-pill">Step 2 &middot; ~90s</span>
                            <span class="cnm-step-eta-pill">Step 3 &middot; ~60s</span>
                        </div>
                        <div class="cnm-starter-chips-row" id="cnmWeeklyReviewStarterChips" role="group" aria-label="1-tap reflection starter prompts" style="margin-bottom: 0;">
                            <button type="button" class="cnm-starter-chip" data-wr-starter="What worked best this week was...">What worked best this week was...</button>
                            <button type="button" class="cnm-starter-chip" data-wr-starter="My main friction point was...">My main friction point was...</button>
                            <button type="button" class="cnm-starter-chip" data-wr-starter="One realistic adjustment for next week is...">One realistic adjustment for next week is...</button>
                        </div>
                    </section>
                    <script>
                    (function() {
                        'use strict';
                        var wrap = document.getElementById('cnmWeeklyReviewStarterChips');
                        if (!wrap) return;
                        wrap.addEventListener('click', function(e) {
                            var chip = e.target && e.target.closest ? e.target.closest('.cnm-starter-chip') : null;
                            if (!chip) return;
                            var starter = chip.getAttribute('data-wr-starter') || '';
                            if (!starter) return;
                            var root = document.getElementById('cnmWrAppRoot');
                            if (!root) return;
                            var textareas = Array.prototype.slice.call(root.querySelectorAll('textarea:not([disabled])'));
                            var target = textareas.find(function(ta) { return ta.offsetParent !== null; }) || textareas[0];
                            if (!target) return;
                            var cur = target.value.trim();
                            target.value = cur ? (cur + '\n' + starter + ' ') : (starter + ' ');
                            target.focus();
                            target.dispatchEvent(new Event('input', { bubbles: true }));
                        });
                    })();
                    </script>
                <?php endif; ?>

                <!-- Dynamic Weekly Review Workspace Root (hydrated immediately from $bootPayload) -->
                <div id="cnmWrAppRoot" class="cnm-wr-app-root"></div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmWrBootScript">
    window.CNM_WEEKLY_REVIEW_BOOT = <?php echo wp_json_encode($bootPayload); ?>;
</script>
<?php cnm_enqueue_print_script('js/refocus-weekly-review.js', 'cnm-refocus-weekly-review', [], true); ?>
</body>
</html>
