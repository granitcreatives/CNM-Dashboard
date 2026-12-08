<?php
/**
 * Template: REFOCUS Progress & Wins v1
 *
 * Canonical Route:
 * - /dashboard/refocus/progress-wins
 *
 * Connected Stores:
 * - Win Vault & Personal Wins / Favourites / Private Notes: wp_cnm_win_vault, wp_cnm_progress_wins_state
 * - Study Streak Engine: StudyActivityService, MissionService, wp_cnm_streaks
 * - Focus Blocks: wp_cnm_focus_sessions
 * - Canonical Planner & Daily Missions: wp_cnm_universal_tool_states (tool_type = 'power_planner', instance_key = 'default')
 * - Practice & Reassessments: wp_cnm_checkpoint_attempts, wp_cnm_practice_events, wp_cnm_practice_reassessments, wp_cnm_practice_reassessment_attempts
 * - Mock Autopsy: wp_cnm_mock_autopsies, wp_cnm_mock_autopsy_items
 * - Weekly Review: wp_cnm_weekly_reviews
 * - Strategy Sessions: wp_cnm_strategy_applications
 * - Rank Snapshot: wp_cnm_universal_tool_states (tool_type = 'rank_snapshot', instance_key = 'default')
 * - XP Ledger: wp_cnm_xp_transactions
 *
 * Variables injected by RefocusProgressWinsController:
 * @var array<string, mixed> $pw_envelope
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
$themeCssVer      = is_file($themeCssDiskPath) ? (string) filemtime($themeCssDiskPath) : '1.1.0';
$pwCssDiskPath    = dirname(__DIR__, 3) . '/assets/css/refocus-progress-wins.css';
$pwCssVer         = is_file($pwCssDiskPath) ? (string) filemtime($pwCssDiskPath) : '1.0.0';
$zenCssDiskPath   = dirname(__DIR__, 3) . '/assets/css/refocus-zen.css';
$zenCssVer        = is_file($zenCssDiskPath) ? (string) filemtime($zenCssDiskPath) : '1.0.0';
$pwJsDiskPath     = dirname(__DIR__, 3) . '/assets/js/refocus-progress-wins.js';
$pwJsVer          = is_file($pwJsDiskPath) ? (string) filemtime($pwJsDiskPath) : '1.0.0';

$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl  = add_query_arg('ver', $themeCssVer, plugins_url('assets/css/refocus-theme.css', $pluginMainFile));
$pwCssUrl     = add_query_arg('ver', $pwCssVer, plugins_url('assets/css/refocus-progress-wins.css', $pluginMainFile));
$zenCssUrl    = add_query_arg('ver', $zenCssVer, plugins_url('assets/css/refocus-zen.css', $pluginMainFile));
$pwJsUrl      = add_query_arg('ver', $pwJsVer, plugins_url('assets/js/refocus-progress-wins.js', $pluginMainFile));

$status          = (string) ($pw_envelope['status'] ?? 'ok');
$canEdit         = !empty($pw_envelope['can_edit']);
$student         = is_array($pw_envelope['student'] ?? null) ? $pw_envelope['student'] : [];
$studentId       = (int) ($student['id'] ?? 0);
$studentName     = (string) ($student['display_name'] ?? 'Student');
$studentInitials = (string) ($student['initials'] ?? 'ST');
$isParentView    = !empty($student['is_parent_view']) || !empty($pw_envelope['is_parent_view']);

$navigation      = is_array($pw_envelope['navigation'] ?? null) ? $pw_envelope['navigation'] : [];
$backWorkspace   = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : ['label' => 'My workspace', 'url' => site_url('/dashboard#today')];
$overviewNav     = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => true];
$navGroups       = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')];

$workspace = is_array($pw_envelope['workspace'] ?? null) ? $pw_envelope['workspace'] : null;

$pwBaseUrl = $isParentView
    ? add_query_arg('student_id', $studentId, site_url('/dashboard/refocus/progress-wins'))
    : site_url('/dashboard/refocus/progress-wins');

$currentLoginReturnUrl = site_url('/dashboard/refocus/progress-wins');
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
    'status'         => $status,
    'can_edit'       => $canEdit,
    'is_parent_view' => $isParentView,
    'student_id'     => $studentId,
    'student_name'   => $studentName,
    'base_page_url'  => $pwBaseUrl,
    'rest_base_url'  => $rest_base_url,
    'rest_nonce'     => $rest_nonce,
    'login_url'      => wp_login_url($currentLoginReturnUrl),
    'workspace'      => $workspace,
];
?>
<!DOCTYPE html>
<?php $cnmRfPageLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($student['id'] ?? $studentId ?? 0)) : 'en'; ?>
<html <?php echo function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs((int) ($student['id'] ?? $studentId ?? 0)) : ('lang="' . esc_attr($cnmRfPageLang) . '" data-cnm-lang="' . esc_attr($cnmRfPageLang) . '"'); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS &middot; Progress &amp; Wins &mdash; CNM Student Workspace</title>
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme'); ?>
    <?php cnm_enqueue_print_style('css/refocus-progress-wins.css', 'cnm-refocus-progress-wins'); ?>
    <?php cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen'); ?>
</head>
<body class="cnm-refocus-theme">
<a class="cnm-rh-skip-link" href="#cnmPwMainContent">Skip to Progress &amp; Wins</a>

<div class="cnm-rh-shell"
     id="cnmPwShell"
     data-pw-status="<?php echo esc_attr($status); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-can-edit="<?php echo $canEdit ? '1' : '0'; ?>"
     data-is-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-rest-base-url="<?php echo esc_url($rest_base_url); ?>"
     data-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"
     data-base-page-url="<?php echo esc_url($pwBaseUrl); ?>"
     data-login-url="<?php echo esc_url(wp_login_url($currentLoginReturnUrl)); ?>">

    <div class="cnm-rh-backdrop" id="cnmRhBackdrop" aria-hidden="true"></div>

    <!-- Program Navigation Rail (Canonical Shared REFOCUS Sidebar) -->
    <?php
    $refocusSidebarPath = dirname(__DIR__, 2) . '/components/refocus-sidebar.php';
    if (file_exists($refocusSidebarPath)) {
        $activeKey = 'progress_wins';
        include $refocusSidebarPath;
    }
    ?>

    <!-- Main Content Column -->
    <div class="cnm-rh-main-wrap">
        <!-- Mobile Header: Hamburger on the left, followed by CNM REFOCUS (Section 3) -->
        <header class="cnm-rh-mobile-topbar cnm-pw-mobile-topbar">
            <div class="cnm-pw-mobile-left">
                <button type="button"
                        class="cnm-rh-menu-btn cnm-pw-hamburger-btn"
                        id="cnmRhMenuBtn"
                        aria-expanded="false"
                        aria-controls="cnmRhNavDrawer"
                        aria-label="Open REFOCUS program menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>
                    </svg>
                </button>
                <div class="cnm-pw-mobile-brand" aria-label="CNM REFOCUS">
                    <span class="cnm-pw-mobile-brand-mark">CNM</span>
                    <span class="cnm-pw-mobile-brand-prog">REFOCUS</span>
                </div>
            </div>
            <div class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($studentInitials); ?></div>
        </header>

        <main class="cnm-pw-main" id="cnmPwMainContent">
<?php if (empty($isParentView) && (!empty($is_trial_expired_readonly) || !empty($snapshot['is_trial_expired_readonly']) || !empty($missions_envelope['is_trial_expired_readonly']) || !empty($missions['is_trial_expired_readonly']) || !empty($focus_envelope['is_trial_expired_readonly']) || !empty($focus['is_trial_expired_readonly']) || !empty($pw_envelope['is_trial_expired_readonly']) || !empty($progress['is_trial_expired_readonly']) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'refocus', 'is_readonly_banner' => true]); } ?>
            <?php if ($status === 'restricted'): ?>
                <section class="cnm-pw-state-card cnm-pw-state-restricted" id="cnmPwRestrictedCard" role="alert">
                    <div class="cnm-pw-eyebrow">PROGRAM ACCESS REQUIRED</div>
                    <h1 class="cnm-pw-page-title">Progress &amp; Wins requires an active REFOCUS entitlement</h1>
                    <p class="cnm-pw-body-copy">
                        <?php echo esc_html((string) ($pw_envelope['error_message'] ?? 'Active REFOCUS program entitlement is required to access Progress & Wins.')); ?>
                    </p>
                    <div class="cnm-pw-state-actions" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                        <?php $rfTr = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTr['can_start_trial'])): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="refocus_gate">Start 7-Day Free Trial</button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=refocus_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REFOCUS Pro &rarr;</a>
                        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">All-5R Pro Pass</a>
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            &larr; Return to Workspace
                        </a>
                    </div>
                </section>
            <?php elseif ($status === 'unavailable' || $workspace === null): ?>
                <section class="cnm-pw-state-card cnm-pw-state-unavailable" id="cnmPwUnavailableCard" role="alert">
                    <div class="cnm-pw-eyebrow">TEMPORARY SERVICE INTERRUPTION</div>
                    <h1 class="cnm-pw-page-title">Progress &amp; Wins is temporarily unavailable</h1>
                    <p class="cnm-pw-body-copy" id="cnmPwUnavailableMsg">
                        <?php echo esc_html((string) ($pw_envelope['error_message'] ?? 'Progress & Wins data could not be loaded right now. Your saved achievements, study logs, and rewards are untouched.')); ?>
                    </p>
                    <div class="cnm-pw-state-actions">
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" id="cnmPwRetryLoadBtn">
                            Retry Loading
                        </button>
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
                            &larr; Return to Workspace
                        </a>
                    </div>
                </section>
            <?php else: ?>
                <?php
                $pwOv = is_array($workspace['overview'] ?? null) ? $workspace['overview'] : [];
                $pwCons = is_array($pwOv['consistency'] ?? null) ? $pwOv['consistency'] : [];
                $pwFocus = is_array($pwOv['recorded_focus_time'] ?? null) ? $pwOv['recorded_focus_time'] : [];
                $pwMissions = is_array($pwOv['daily_missions'] ?? null) ? $pwOv['daily_missions'] : [];
                $pwWle = is_array($pwOv['work_learning_evidence'] ?? null) ? $pwOv['work_learning_evidence'] : [];
                $pwCr = is_array($pwWle['correction_reassessment'] ?? null) ? $pwWle['correction_reassessment'] : [];
                $pwLifetime = is_array($pwOv['lifetime_milestones'] ?? null)
                    ? $pwOv['lifetime_milestones']
                    : (is_array($workspace['lifetime_milestones'] ?? null) ? $workspace['lifetime_milestones'] : []);

                $streakActual = isset($pwLifetime['streak']) || isset($pwLifetime['longest_streak']) || isset($pwLifetime['current_streak'])
                    ? max(
                        (int) ($pwLifetime['streak'] ?? 0),
                        (int) ($pwLifetime['current_streak'] ?? 0),
                        (int) ($pwLifetime['longest_streak'] ?? 0)
                    )
                    : (($pwCons['status'] ?? '') === 'available'
                        ? max((int) ($pwCons['current_streak'] ?? 0), (int) ($pwCons['best_streak'] ?? 0))
                        : 0);
                $focusActual = isset($pwLifetime['focus']) || isset($pwLifetime['focus_sessions'])
                    ? (int) ($pwLifetime['focus'] ?? $pwLifetime['focus_sessions'] ?? 0)
                    : (($pwFocus['status'] ?? '') === 'available'
                        ? (int) ($pwFocus['eligible_session_count'] ?? 0)
                        : 0);
                $autopsyActual = isset($pwLifetime['autopsy']) || isset($pwLifetime['completed_autopsies'])
                    ? (int) ($pwLifetime['autopsy'] ?? $pwLifetime['completed_autopsies'] ?? 0)
                    : (($pwCr['status'] ?? '') === 'available'
                        ? ((int) ($pwCr['autopsies_completed_in_range'] ?? 0) + (int) ($pwCr['reassessments_passed_in_rng'] ?? 0))
                        : 0);
                $plannerActual = isset($pwLifetime['planner']) || isset($pwLifetime['completed_tasks'])
                    ? (int) ($pwLifetime['planner'] ?? $pwLifetime['completed_tasks'] ?? 0)
                    : (($pwMissions['status'] ?? '') === 'available'
                        ? (int) ($pwMissions['completed_count'] ?? 0)
                        : 0);

                $milestones = [
                    [
                        'id'     => 'streak',
                        'icon'   => '&#128293;',
                        'name'   => 'Streak Ignited',
                        'desc'   => 'Reach a 3-day qualifying study streak',
                        'actual' => $streakActual,
                        'target' => 3,
                        'unit'   => 'days',
                    ],
                    [
                        'id'     => 'focus',
                        'icon'   => '&#9201;',
                        'name'   => 'Deep Focus Builder',
                        'desc'   => 'Complete 2 eligible timed Focus Blocks',
                        'actual' => $focusActual,
                        'target' => 2,
                        'unit'   => 'blocks',
                    ],
                    [
                        'id'     => 'autopsy',
                        'icon'   => '&#128300;',
                        'name'   => 'Mistake Crusher',
                        'desc'   => 'Complete 2 Mock Autopsies or reassessments',
                        'actual' => $autopsyActual,
                        'target' => 2,
                        'unit'   => 'verified',
                    ],
                    [
                        'id'     => 'planner',
                        'icon'   => '&#127942;',
                        'name'   => 'Consistent Planner',
                        'desc'   => 'Finish 5 scheduled Daily Missions',
                        'actual' => $plannerActual,
                        'target' => 5,
                        'unit'   => 'missions',
                    ],
                ];
                $unlockedCount = 0;
                foreach ($milestones as $msItem) {
                    if ($msItem['actual'] >= $msItem['target']) {
                        $unlockedCount++;
                    }
                }
                ?>
                <!-- Wave 2: Evidence-Backed Milestone Badge Showcase (Parent-safe public overview evidence only) -->
                <section class="cnm-w2-hud-card" id="cnmPwMilestoneStrip" aria-label="Evidence-backed milestone badges">
                    <div class="cnm-w2-hud-head">
                        <div>
                            <div class="cnm-w2-eyebrow">Evidence-Backed Milestone Showcase</div>
                            <h2 class="cnm-w2-title">Earned purely from recorded Focus Blocks, Missions, Streaks &amp; Reassessments</h2>
                        </div>
                        <span class="cnm-w2-pill cnm-w2-pill--gold" id="cnmPwMilestoneSummaryPill">
                            <?php echo esc_html($unlockedCount . ' / ' . count($milestones) . ' Unlocked'); ?>
                        </span>
                    </div>
                    <div class="cnm-pw-badges-grid">
                        <?php foreach ($milestones as $ms): ?>
                            <?php
                            $isUnlocked = $ms['actual'] >= $ms['target'];
                            $msPct = $ms['target'] > 0 ? min(100, (int) round(($ms['actual'] / $ms['target']) * 100)) : 0;
                            $displayActual = min($ms['actual'], $ms['target']);
                            ?>
                            <article class="cnm-pw-milestone-card <?php echo $isUnlocked ? 'is-unlocked' : ''; ?>" data-ms-id="<?php echo esc_attr($ms['id']); ?>">
                                <div>
                                    <div class="cnm-pw-ms-top">
                                        <span class="cnm-pw-ms-icon" aria-hidden="true"><?php echo esc_html((string) $ms['icon']); ?></span>
                                        <span class="cnm-pw-ms-state"><?php echo $isUnlocked ? 'Unlocked' : 'In progress'; ?></span>
                                    </div>
                                    <div class="cnm-pw-ms-name" style="margin-top:8px;"><?php echo esc_html($ms['name']); ?></div>
                                    <div class="cnm-pw-ms-desc"><?php echo esc_html($ms['desc']); ?></div>
                                </div>
                                <div class="cnm-pw-ms-bar-wrap">
                                    <div class="cnm-pw-ms-bar-meta">
                                        <span><?php echo esc_html($displayActual . ' / ' . $ms['target'] . ' ' . $ms['unit']); ?></span>
                                        <span><?php echo esc_html($msPct . '%'); ?></span>
                                    </div>
                                    <div class="cnm-pw-ms-track" role="progressbar" aria-label="<?php echo esc_attr($ms['name']); ?> progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $msPct); ?>">
                                        <div class="cnm-pw-ms-fill" style="width: <?php echo esc_attr((string) $msPct); ?>%;"></div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <div id="cnmPwAppRoot" class="cnm-pw-app-root"></div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script id="cnmProgressWinsBootData" type="application/json"><?php echo wp_json_encode($bootPayload); ?></script>
<?php cnm_enqueue_print_script('js/refocus-progress-wins.js', 'cnm-refocus-progress-wins', [], true); ?>
</body>
</html>
