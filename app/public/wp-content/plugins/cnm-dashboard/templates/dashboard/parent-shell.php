<?php
/**
 * CNM Student OS — Rebuilt Multi-Child Parent Portal Shell
 *
 * Features:
 * - Multi-child switcher + accessible "Link Another Child" modal (verified parent_share_code, CNMUI.trapFocus)
 * - EN | हिं Hindi Toggle (cnm-i18n.js) + Daylight Light Mode Toggle (cnm-design-tokens.css)
 * - Live Weekly Academic Summary Cards (Focus Minutes, Missions Completed, Recent Verified Tests, Active Plan / Trial)
 * - Printable Weekly Parent Digest (window.print() + @media print rules)
 * - Direct "Renew / Upgrade for Child" CTA -> /checkout?student_id={activeChildId}
 * - Direct Read-Only Jump Links to REFOCUS Weekly Planner, Progress & Wins, and Mock Autopsy
 * - Explicit Minor Privacy Card affirming REWIRE personal reflections stay private
 * - Zero dead controls, zero commented-out stubs, zero native alert/confirm/prompt
 */

$cnmPluginMainFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmTokensCssPath  = dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css';
$cnmTokensCssVer   = file_exists($cnmTokensCssPath) ? (string) filemtime($cnmTokensCssPath) : '1.0.0';
$cnmUiJsPath       = dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js';
$cnmUiJsVer        = file_exists($cnmUiJsPath) ? (string) filemtime($cnmUiJsPath) : '1.0.0';
$cnmZenCssPath     = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer      = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';

$activeChildId  = (int) ($active_child_id ?? ($dto->studentId ?? 0));
$linkedChildren = is_array($linked_children ?? null) ? $linked_children : [];
if (empty($linkedChildren) && $activeChildId > 0) {
    $linkedChildren = [[
        'student_id'        => $activeChildId,
        'display_name'      => (string) ($dto->userName ?? 'Student'),
        'target_exam'       => (string) (get_user_meta($activeChildId, 'cnm_target_exam', true) ?: 'General Curriculum'),
        'relationship_type' => 'Parent',
    ]];
}

$parentSummary = is_array($parent_summary ?? null) ? $parent_summary : [];
$weeklyFocusMinutes    = (int) ($parentSummary['weekly_focus_minutes'] ?? 0);
$weeklyFocusSessions   = (int) ($parentSummary['weekly_focus_sessions'] ?? 0);
$completedMissionsWeek = (int) ($parentSummary['completed_missions_week'] ?? 0);
$recentTestsCount      = (int) ($parentSummary['recent_tests_count'] ?? count($test_history ?? []));
$latestTest            = is_array($parentSummary['latest_test'] ?? null) ? $parentSummary['latest_test'] : null;
$planStatus            = is_array($parentSummary['plan_status'] ?? null) ? $parentSummary['plan_status'] : [
    'tier_label'     => 'Active Workspace',
    'expiry_display' => 'Manage child plan anytime',
    'needs_upgrade'  => true,
    'active_products'=> [],
];
$weekStartDate = (string) ($parentSummary['week_start_date'] ?? date('Y-m-d', strtotime('monday this week')));
$targetExam    = (string) (get_user_meta($activeChildId, 'cnm_target_exam', true) ?: 'JEE / NEET Core');
$checkoutChildUrl = home_url('/checkout?student_id=' . $activeChildId);
$weeklyPlannerUrl = home_url('/dashboard/refocus/weekly-planner?student_id=' . $activeChildId);
$progressWinsUrl  = home_url('/dashboard/refocus/progress-wins?student_id=' . $activeChildId);
$mockAutopsyUrl   = home_url('/dashboard/refocus/mock-autopsy?student_id=' . $activeChildId);
$parentRestNonce  = (string) ($rest_nonce ?? wp_create_nonce('wp_rest'));
$activeLang       = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($activeChildId) : 'en';
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
}
?>
<style>
.cnm-parent-exec-shell .cnm-sidebar .cnm-sidebar-brand-collapsed { display: none !important; }
@media (min-width: 640px) and (max-width: 1023px) {
    .cnm-parent-exec-shell .cnm-sidebar .cnm-sidebar-brand-collapsed { display: flex !important; }
}
.cnm-parent-exec-shell .cnm-sidebar.collapsed .cnm-sidebar-brand,
.cnm-parent-exec-shell .cnm-sidebar.is-collapsed .cnm-sidebar-brand { display: none !important; }
.cnm-parent-exec-shell .cnm-sidebar.collapsed .cnm-sidebar-brand-collapsed,
.cnm-parent-exec-shell .cnm-sidebar.is-collapsed .cnm-sidebar-brand-collapsed { display: flex !important; }

.cnm-parent-exec-shell .cnm-navbar { height: auto !important; min-height: 68px; padding: 10px 18px !important; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.cnm-parent-exec-shell .cnm-navbar-left { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-width: 0; }
.cnm-parent-exec-shell .cnm-navbar-right { display: flex; align-items: center; gap: 8px !important; flex-wrap: wrap; margin-left: auto; }
.cnm-parent-toolbar-group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cnm-parent-child-controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cnm-parent-exec-shell .cnm-navbar .cnm-profile-pill { padding: 4px 10px; gap: 8px; flex-shrink: 0; }
.cnm-parent-exec-shell .cnm-navbar .cnm-profile-info { max-width: 128px; overflow: hidden; }
.cnm-parent-exec-shell .cnm-navbar .cnm-profile-name,
.cnm-parent-exec-shell .cnm-navbar .cnm-profile-exam { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (min-width: 1200px) {
    .cnm-parent-exec-shell .cnm-navbar { flex-wrap: nowrap; }
    .cnm-parent-exec-shell .cnm-navbar-left,
    .cnm-parent-exec-shell .cnm-navbar-right,
    .cnm-parent-child-controls { flex-wrap: nowrap; }
}
.cnm-parent-child-select { min-height: 44px; max-width: 196px; padding: 6px 10px; border-radius: 10px; border: 1px solid var(--cnm-surface-border-strong, rgba(148,163,184,0.36)); background: var(--cnm-surface-elevated, #18253C); color: var(--cnm-ink-primary, #F8FAFC); font-size: 12.5px; font-weight: 600; cursor: pointer; text-overflow: ellipsis; }
.cnm-parent-action-btn { min-height: 44px; padding: 8px 11px; border-radius: 10px; border: 1px solid var(--cnm-surface-border-strong, rgba(148,163,184,0.36)); background: var(--cnm-surface-elevated, #18253C); color: var(--cnm-ink-primary, #F8FAFC); font-size: 12px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; white-space: nowrap; flex-shrink: 0; }
.cnm-parent-action-btn:hover { border-color: var(--cnm-gold, #F2B84B); }
.cnm-parent-action-btn.is-gold { background: var(--cnm-gold, #F2B84B); color: var(--cnm-gold-ink, #17120A); border-color: var(--cnm-gold, #F2B84B); font-weight: 700; }
.cnm-parent-action-btn.is-gold:hover { background: var(--cnm-gold-hover, #F5C76B); color: var(--cnm-gold-ink, #17120A); }

.cnm-parent-digest-eyebrow { margin: 0 0 4px; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.08em; color: var(--cnm-ink-muted, #94A3B8); font-weight: 700; }
.cnm-parent-muted { color: var(--cnm-ink-muted, #94A3B8); }
.cnm-parent-gold-link { margin-top: 4px; font-size: 12px; font-weight: 700; color: var(--cnm-gold-text, #F2B84B); text-decoration: none; display: inline-block; }
.cnm-parent-gold-link:hover { text-decoration: underline; }

.cnm-parent-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 22px; }
.cnm-parent-kpi-card { background: var(--cnm-surface-card, #121C2E); border: 1px solid var(--cnm-surface-border, rgba(148,163,184,0.22)); border-radius: 14px; padding: 18px; display: flex; flex-direction: column; gap: 6px; }
.cnm-parent-kpi-eyebrow { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: var(--cnm-ink-muted, #94A3B8); font-weight: 700; }
.cnm-parent-kpi-val { font-size: 26px; font-weight: 800; color: var(--cnm-ink-primary, #F8FAFC); line-height: 1.15; }
.cnm-parent-kpi-sub { font-size: 12px; color: var(--cnm-ink-muted, #94A3B8); line-height: 1.45; }

.cnm-parent-jump-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-bottom: 22px; }
.cnm-parent-jump-card { background: var(--cnm-surface-card, #121C2E); border: 1px solid var(--cnm-surface-border, rgba(148,163,184,0.22)); border-radius: 12px; padding: 16px; text-decoration: none; color: var(--cnm-ink-primary, #F8FAFC); display: flex; flex-direction: column; gap: 6px; transition: border-color 0.15s ease, transform 0.15s ease; }
.cnm-parent-jump-card:hover { border-color: var(--cnm-gold, #F2B84B); transform: translateY(-1px); }

.cnm-parent-privacy-card { background: var(--cnm-surface-elevated, #18253C); border: 1px solid rgba(56, 189, 248, 0.35); border-radius: 14px; padding: 18px 20px; margin-bottom: 22px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.cnm-parent-privacy-eyebrow { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 700; color: var(--cnm-status-info, #38BDF8); display: block; }
.cnm-parent-privacy-title { margin: 4px 0 6px; font-size: 16px; color: var(--cnm-ink-primary, #F8FAFC); }
.cnm-parent-privacy-copy { margin: 0; font-size: 13px; color: var(--cnm-ink-secondary, #CBD5E1); max-width: 720px; line-height: 1.55; }
.cnm-parent-privacy-badge { padding: 6px 12px; border-radius: 999px; font-size: 11.5px; font-weight: 700; border: 1px solid rgba(56, 189, 248, 0.45); background: var(--cnm-status-info-bg, rgba(56, 189, 248, 0.14)); color: var(--cnm-status-info, #38BDF8); white-space: nowrap; }

.cnm-parent-scope-badge { font-size: 11px; background: var(--cnm-status-info-bg, rgba(56, 189, 248, 0.14)); color: var(--cnm-status-info, #38BDF8); border: 1px solid rgba(56, 189, 248, 0.35); padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block; }
.cnm-parent-badge-success { background: var(--cnm-status-success-bg, rgba(52, 211, 153, 0.14)); border: 1px solid rgba(52, 211, 153, 0.32); color: var(--cnm-status-success, #34D399); font-size: 11px; padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block; }
.cnm-parent-badge-warning { background: var(--cnm-status-warning-bg, rgba(251, 191, 36, 0.16)); border: 1px solid rgba(251, 191, 36, 0.35); color: var(--cnm-status-warning, #FBBF24); font-size: 11px; padding: 4px 10px; border-radius: 12px; font-weight: 700; display: inline-block; }
.cnm-parent-status-done { color: var(--cnm-status-success, #34D399); font-weight: 600; font-size: 12px; }
.cnm-parent-score-pct { font-size: 12px; font-weight: 600; color: var(--cnm-gold-text, #F2B84B); display: block; margin-top: 2px; }

.cnm-parent-card-head { padding: 20px; border-bottom: 1px solid var(--cnm-surface-border, rgba(148,163,184,0.22)); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.cnm-parent-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 13px; }
.cnm-parent-table thead { background: var(--cnm-surface-elevated, rgba(0,0,0,0.25)); border-bottom: 1px solid var(--cnm-surface-border, rgba(148,163,184,0.22)); }
.cnm-parent-table th { padding: 13px 18px; color: var(--cnm-ink-muted, #94A3B8); font-weight: 700; text-transform: uppercase; font-size: 10.5px; letter-spacing: 0.08em; }
.cnm-parent-table td { padding: 14px 18px; color: var(--cnm-ink-primary, #F8FAFC); border-bottom: 1px solid var(--cnm-surface-border, rgba(148,163,184,0.16)); }

.cnm-parent-modal-backdrop { position: fixed; inset: 0; background: rgba(4, 9, 18, 0.72); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 16px; }
.cnm-parent-modal-card { width: 100%; max-width: 480px; background: var(--cnm-surface-card, #121C2E); color: var(--cnm-ink-primary, #F8FAFC); border: 1px solid var(--cnm-surface-border-strong, rgba(148,163,184,0.36)); border-radius: 16px; padding: 24px; box-shadow: var(--cnm-shadow-lg, 0 24px 60px rgba(0,0,0,0.45)); }
.cnm-parent-modal-input { width: 100%; min-height: 44px; padding: 10px 12px; border-radius: 10px; border: 1px solid var(--cnm-surface-border-strong, rgba(148,163,184,0.36)); background: var(--cnm-surface-input, #0D1626); color: var(--cnm-ink-primary, #F8FAFC); font-size: 14px; font-weight: 600; box-sizing: border-box; }
.cnm-parent-modal-error { display: none; color: var(--cnm-status-error, #F87171); font-size: 12.5px; font-weight: 600; }

/* Daylight Light Mode High-Contrast Overrides (>= 5.5:1 WCAG AA Everywhere) */
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-navbar { background: #FFFFFF !important; border-bottom: 1px solid #E2E8F0 !important; color: #0F172A !important; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06); }
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-navbar .cnm-mobile-toggle { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-navbar .cnm-profile-pill { background: #F8FAFC; border-color: #CBD5E1; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-navbar .cnm-profile-name { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-navbar .cnm-profile-exam { color: #475569; }
html[data-cnm-theme="light"] .cnm-parent-exec-shell .cnm-title-dashboard { background: none !important; -webkit-background-clip: border-box !important; background-clip: border-box !important; -webkit-text-fill-color: #0F172A !important; color: #0F172A !important; }
html[data-cnm-theme="light"] .cnm-parent-child-select,
html[data-cnm-theme="light"] .cnm-parent-action-btn,
html[data-cnm-theme="light"] .cnm-parent-modal-input { background: #FFFFFF; color: #0F172A; border-color: #CBD5E1; }
html[data-cnm-theme="light"] .cnm-parent-action-btn.is-gold { background: #F2B84B; color: #17120A; border-color: #D49B2A; }
html[data-cnm-theme="light"] .cnm-parent-action-btn.is-gold:hover { background: #E5A732; color: #17120A; }
html[data-cnm-theme="light"] .cnm-parent-kpi-card,
html[data-cnm-theme="light"] .cnm-parent-jump-card,
html[data-cnm-theme="light"] .cnm-parent-modal-card { background: #FFFFFF; color: #0F172A; border-color: #CBD5E1; }
html[data-cnm-theme="light"] .cnm-parent-kpi-val,
html[data-cnm-theme="light"] .cnm-parent-table td,
html[data-cnm-theme="light"] .cnm-parent-privacy-title { color: #0F172A; }
html[data-cnm-theme="light"] .cnm-parent-digest-eyebrow,
html[data-cnm-theme="light"] .cnm-parent-kpi-eyebrow,
html[data-cnm-theme="light"] .cnm-parent-kpi-sub,
html[data-cnm-theme="light"] .cnm-parent-muted,
html[data-cnm-theme="light"] .cnm-parent-table th { color: #475569; }
html[data-cnm-theme="light"] .cnm-parent-gold-link,
html[data-cnm-theme="light"] .cnm-parent-score-pct { color: #8A5200; }
html[data-cnm-theme="light"] .cnm-parent-table thead { background: #F8FAFC; border-bottom-color: #E2E8F0; }
html[data-cnm-theme="light"] .cnm-parent-privacy-card { background: #F0F9FF; border-color: #7DD3FC; color: #0F172A; }
html[data-cnm-theme="light"] .cnm-parent-privacy-eyebrow { color: #0369A1; }
html[data-cnm-theme="light"] .cnm-parent-privacy-copy { color: #334155; }
html[data-cnm-theme="light"] .cnm-parent-privacy-badge,
html[data-cnm-theme="light"] .cnm-parent-scope-badge { background: #E0F2FE; border-color: #0284C7; color: #0369A1; }
html[data-cnm-theme="light"] .cnm-parent-badge-success { background: #D1FAE5; border-color: #059669; color: #047857; }
html[data-cnm-theme="light"] .cnm-parent-status-done { color: #047857; }
html[data-cnm-theme="light"] .cnm-parent-badge-warning { background: #FEF3C7; border-color: #D97706; color: #92400E; }
html[data-cnm-theme="light"] .cnm-parent-modal-error { color: #B91C1C; }

@media print {
    .cnm-sidebar, .cnm-navbar, .cnm-parent-no-print, #cnmLinkChildModal, .cnm-skip-link { display: none !important; }
    .cnm-app-wrapper, .cnm-workspace, .cnm-main-content { display: block !important; width: 100% !important; margin: 0 !important; padding: 0 !important; background: #FFFFFF !important; color: #000000 !important; }
    .cnm-parent-kpi-card, .cnm-card, .cnm-parent-privacy-card { break-inside: avoid; border: 1px solid #CBD5E1 !important; background: #FFFFFF !important; color: #000000 !important; }
    .cnm-parent-kpi-val, .cnm-parent-table td, .cnm-parent-table th { color: #000000 !important; }
}
</style>

<a href="#main-content" class="cnm-skip-link"><?php echo cnm_esc_t('Skip to main content', $activeLang); ?></a>
<div class="cnm-app-wrapper cnm-parent-exec-shell">
    <!-- Sidebar -->
    <aside class="cnm-sidebar" id="cnmSidebar">
        <div class="cnm-sidebar-brand">
            <span class="cnm-brand-logo">CNM SYSTEM LABS</span>
            <span class="cnm-brand-sub"><?php echo cnm_esc_t('PARENT PORTAL', $activeLang); ?></span>
        </div>
        <div class="cnm-sidebar-brand-collapsed">CNM</div>

        <nav class="cnm-sidebar-nav" aria-label="Parent Portal Navigation">
            <a href="#page-dashboard" class="cnm-nav-link active" data-target="dashboard">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('Weekly Overview', $activeLang); ?></span>
            </a>
            <a href="#page-rise-score" class="cnm-nav-link" data-target="rise-score">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('RISE Score Logs', $activeLang); ?></span>
            </a>
            <a href="<?php echo esc_url($weeklyPlannerUrl); ?>" class="cnm-nav-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('Weekly Planner', $activeLang); ?></span>
            </a>
            <a href="<?php echo esc_url($progressWinsUrl); ?>" class="cnm-nav-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('Progress & Wins', $activeLang); ?></span>
            </a>
            <a href="<?php echo esc_url($mockAutopsyUrl); ?>" class="cnm-nav-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('Mock Autopsy', $activeLang); ?></span>
            </a>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-nav-link cnm-logout-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span class="cnm-nav-label"><?php echo cnm_esc_t('Logout', $activeLang); ?></span>
            </a>
        </nav>

        <div class="cnm-sidebar-bottom-card">
            <span class="cnm-rank-engine-title"><?php echo cnm_esc_t('Student Readiness', $activeLang); ?></span>
            <span class="cnm-rank-engine-sub"><?php echo cnm_esc_t('Read-Only Parent Scope', $activeLang); ?></span>
            <div class="cnm-rank-engine-stats">
                <span><?php echo cnm_esc_t('Readiness', $activeLang); ?></span>
                <span><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Calibrating'; ?></span>
            </div>
            <div class="cnm-progress-bar">
                <div class="cnm-progress-fill" style="width: <?php echo $dto->readinessUnlocked ? esc_attr($dto->readinessScore) : 0; ?>%;"></div>
            </div>
        </div>
    </aside>

    <!-- Workspace Panel -->
    <div class="cnm-workspace">
        <header class="cnm-navbar">
            <div class="cnm-navbar-left cnm-parent-toolbar-group">
                <button type="button" class="cnm-mobile-toggle" id="mobileToggle" aria-label="Toggle navigation" style="min-width: 44px; min-height: 44px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>

                <!-- Multi-Child Switcher -->
                <div class="cnm-parent-child-controls">
                    <label for="cnmParentChildSwitcher" class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Select Child</label>
                    <select id="cnmParentChildSwitcher" class="cnm-parent-child-select" aria-label="Switch active child">
                        <?php foreach ($linkedChildren as $child): ?>
                            <option value="<?php echo (int) $child['student_id']; ?>" <?php selected((int) $child['student_id'], $activeChildId); ?>>
                                <?php echo esc_html($child['display_name'] . ' · ' . $child['target_exam']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="cnmBtnOpenLinkChildModal" class="cnm-parent-action-btn">
                        <?php echo cnm_esc_t('+ Link Another Child', $activeLang); ?>
                    </button>
                </div>
            </div>

            <div class="cnm-navbar-right cnm-parent-toolbar-group">
                <!-- EN | हिंदी Toggle -->
                <?php if (function_exists('cnm_render_lang_toggle_html')) {
                    echo cnm_render_lang_toggle_html($activeLang, 'header'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>

                <!-- Daylight Light Mode Toggle -->
                <button type="button" id="cnmParentThemeToggle" class="cnm-parent-action-btn" aria-pressed="false" aria-label="<?php echo cnm_esc_t('Toggle Daylight Light Mode', $activeLang); ?>">
                    <span id="cnmParentThemeLabel"><?php echo cnm_esc_t('Daylight Mode', $activeLang); ?></span>
                </button>

                <!-- Printable Weekly Parent Digest -->
                <button type="button" id="cnmBtnPrintParentDigest" class="cnm-parent-action-btn">
                    <?php echo cnm_esc_t('Print Weekly Digest', $activeLang); ?>
                </button>

                <!-- Active Child Profile Pill -->
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr((string) $dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name" data-no-i18n="1"><?php echo esc_html($dto->userName); ?></span>
                        <span class="cnm-profile-exam">Target: <?php echo esc_html($targetExam); ?></span>
                    </div>
                </div>

                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-parent-action-btn" aria-label="<?php echo cnm_esc_t('Sign Out', $activeLang); ?>">
                    <?php echo cnm_esc_t('Sign Out', $activeLang); ?>
                </a>
            </div>
        </header>

        <main id="main-content" class="cnm-main-content" tabindex="-1">
            <div style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
                <div>
                    <p class="cnm-parent-digest-eyebrow">
                        Weekly Parent Digest &middot; Week of <?php echo esc_html(date('d M Y', strtotime($weekStartDate))); ?>
                    </p>
                    <h1 class="cnm-title-dashboard" id="pageTitle" style="margin: 0;">
                        <?php echo esc_html($dto->userName); ?> &mdash; Parent Overview
                    </h1>
                </div>
                <div class="cnm-parent-toolbar-group cnm-parent-no-print">
                    <a href="<?php echo esc_url($checkoutChildUrl); ?>" id="cnmParentRenewUpgradeCta" class="cnm-parent-action-btn is-gold">
                        Renew / Upgrade for <?php echo esc_html($dto->userName); ?> &rarr;
                    </a>
                </div>
            </div>

            <!-- Dashboard Page View -->
            <div class="cnm-content-page" id="page-dashboard">
                <!-- Live Weekly Academic Summary Cards -->
                <section class="cnm-parent-kpi-grid" aria-label="Weekly Academic Summary">
                    <div class="cnm-parent-kpi-card" id="cnmParentCardFocus">
                        <span class="cnm-parent-kpi-eyebrow">Study Focus Time (7 Days)</span>
                        <div class="cnm-parent-kpi-val"><?php echo (int) $weeklyFocusMinutes; ?> min</div>
                        <span class="cnm-parent-kpi-sub">
                            <?php echo (int) $weeklyFocusSessions; ?> completed focus session<?php echo $weeklyFocusSessions === 1 ? '' : 's'; ?> verified on timer.
                        </span>
                    </div>

                    <div class="cnm-parent-kpi-card" id="cnmParentCardMissions">
                        <span class="cnm-parent-kpi-eyebrow">Missions Completed (7 Days)</span>
                        <div class="cnm-parent-kpi-val"><?php echo (int) $completedMissionsWeek; ?></div>
                        <span class="cnm-parent-kpi-sub">
                            Planned study &amp; revision blocks confirmed finished this week.
                        </span>
                    </div>

                    <div class="cnm-parent-kpi-card" id="cnmParentCardTests">
                        <span class="cnm-parent-kpi-eyebrow">Recent Verified Tests</span>
                        <div class="cnm-parent-kpi-val">
                            <?php echo $latestTest ? esc_html((string) $latestTest['percentage'] . '%') : esc_html((string) $recentTestsCount . ' Logged'); ?>
                        </div>
                        <span class="cnm-parent-kpi-sub">
                            <?php if ($latestTest): ?>
                                Latest: <?php echo esc_html($latestTest['name']); ?> (<?php echo esc_html($latestTest['score']); ?>)
                            <?php else: ?>
                                <?php echo (int) $recentTestsCount; ?> test score records logged so far.
                            <?php endif; ?>
                        </span>
                    </div>

                    <div class="cnm-parent-kpi-card" id="cnmParentCardPlan">
                        <span class="cnm-parent-kpi-eyebrow">Active Plan / Trial Status</span>
                        <div class="cnm-parent-kpi-val" style="font-size: 19px;"><?php echo esc_html((string) ($planStatus['tier_label'] ?? 'Starter')); ?></div>
                        <span class="cnm-parent-kpi-sub"><?php echo esc_html((string) ($planStatus['expiry_display'] ?? '')); ?></span>
                        <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-no-print cnm-parent-gold-link">
                            Manage / Upgrade Plan &rarr;
                        </a>
                    </div>
                </section>

                <!-- Direct Read-Only Jump Links -->
                <section class="cnm-parent-jump-grid cnm-parent-no-print" aria-label="Direct Read-Only Academic Views">
                    <a href="<?php echo esc_url($weeklyPlannerUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpPlanner">
                        <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
                        <strong style="font-size: 15px;">Weekly Study Planner &rarr;</strong>
                        <span class="cnm-parent-kpi-sub">View scheduled blocks, subject balance, and planned weekly capacity.</span>
                    </a>
                    <a href="<?php echo esc_url($progressWinsUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpProgress">
                        <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
                        <strong style="font-size: 15px;">Progress &amp; Wins &rarr;</strong>
                        <span class="cnm-parent-kpi-sub">Inspect verified academic milestones, streaks, and activity history.</span>
                    </a>
                    <a href="<?php echo esc_url($mockAutopsyUrl); ?>" class="cnm-parent-jump-card" id="cnmParentJumpAutopsy">
                        <span class="cnm-parent-kpi-eyebrow">REFOCUS · Read-Only</span>
                        <strong style="font-size: 15px;">Mock Autopsy &rarr;</strong>
                        <span class="cnm-parent-kpi-sub">Review test error categories and scheduled follow-through corrections.</span>
                    </a>
                </section>

                <!-- Explicit Minor Privacy Boundary Card -->
                <section class="cnm-parent-privacy-card" id="cnmParentMinorPrivacyCard" aria-label="Student Privacy Protection">
                    <div>
                        <span class="cnm-parent-privacy-eyebrow">Minor Privacy Protection &middot; Psychological Safety</span>
                        <h2 class="cnm-parent-privacy-title">Personal REWIRE Reflections Remain Strictly Private</h2>
                        <p class="cnm-parent-privacy-copy">
                            Your Parent Portal shows verified academic consistency, focus time, lessons, and test scores. Personal mindset journals, REWIRE brain dumps, stress logs, and private annotations stay confidential to your child so they can reflect honestly without pressure.
                        </p>
                    </div>
                    <span class="cnm-parent-privacy-badge">
                        REWIRE Private Space Protected
                    </span>
                </section>

                <div class="cnm-cards-grid">
                    <!-- 1. Student Readiness Tracker Ring Card -->
                    <?php echo cnm_view('components/progress-ring-card', [
                        'title'       => 'Student Readiness Tracker',
                        'value'       => $dto->readinessUnlocked ? $dto->readinessScore : 0,
                        'displayText' => $dto->readinessUnlocked ? null : 'Collecting Data',
                        'badge'       => $dto->readinessUnlocked ? ucfirst($dto->readinessStatus) : 'Collecting Data',
                        'footer_text' => $dto->readinessUnlocked ? 'Readiness scoring reflects verified preparation momentum.' : 'More weekly study activity is required before readiness insights unlock.',
                    ]); ?>

                    <!-- 2. Missions Progression Chart Card -->
                    <?php
                    $missionLabels = [];
                    $missionData   = [];
                    $hasMissionData = false;
                    for ($i = 6; $i >= 0; $i--) {
                        $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                        $missionLabels[] = date('D', strtotime("-{$i} days"));
                        $val = (int) ($dto->weeklyMissionsHistory[$dateStr] ?? 0);
                        if ($val > 0) {
                            $hasMissionData = true;
                        }
                        $missionData[] = $val;
                    }
                    if ($hasMissionData) {
                        echo cnm_view('components/chart-card', [
                            'title'      => 'Missions Progression',
                            'chart_id'   => 'parent_missions_progression',
                            'chart_type' => 'bar',
                            'labels'     => $missionLabels,
                            'datasets'   => [[
                                'label' => 'Completed Missions',
                                'data'  => $missionData,
                            ]],
                            'footer_text' => 'Weekly overview of completed student daily missions.',
                        ]);
                    } else {
                        echo cnm_view('components/empty-state', [
                            'title'       => 'No Missions Completed Yet',
                            'description' => 'Completed daily study missions will appear here once your child logs daily study blocks.',
                            'icon'        => '🎯',
                        ]);
                    }
                    ?>
                </div>

                <!-- 3. Academic Progress & Learning Ledger Card -->
                <div class="cnm-card" style="margin-top: 24px; padding: 0; overflow: hidden; width: 100%;">
                    <div class="cnm-parent-card-head">
                        <div>
                            <span class="cnm-title-section">ACADEMIC PROGRESS &amp; LEARNING LEDGER</span>
                            <p class="cnm-text-body cnm-parent-muted" style="margin-top: 4px; font-size: 12px;">Verified concept lessons, learning checkpoints, and problem-solving completions.</p>
                        </div>
                        <span class="cnm-parent-scope-badge">
                            Academic Scope (Confidential reflections redacted)
                        </span>
                    </div>

                    <?php if (empty($academic_journey)) : ?>
                        <div class="cnm-parent-muted" style="padding: 40px; text-align: center;">
                            No academic activity or checkpoint submissions logged for this student yet.
                        </div>
                    <?php else : ?>
                        <div style="overflow-x: auto; width: 100%;">
                            <table class="cnm-parent-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Activity</th>
                                        <th>Subject / Topic</th>
                                        <th>Score / Status</th>
                                        <th style="text-align: right;">Category</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($academic_journey as $ev) : ?>
                                        <tr>
                                            <td style="font-weight: 600;">
                                                <?php echo esc_html($ev['formatted_date'] ?? ($ev['occurred_at'] ?? '')); ?>
                                            </td>
                                            <td>
                                                <span style="font-weight: 700; display: block; font-size: 14px;" data-no-i18n="1">
                                                    <?php echo esc_html($ev['title'] ?? ($ev['event_type'] ?? '')); ?>
                                                </span>
                                                <span class="cnm-parent-muted" style="font-size: 11.5px; display: block; margin-top: 2px;">
                                                    <?php echo esc_html($ev['subtitle'] ?? ''); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php
                                                $p = is_array($ev['payload'] ?? null) ? $ev['payload'] : (json_decode($ev['payload_json'] ?? '{}', true) ?: []);
                                                $taxParts = array_filter([$p['subject_name'] ?? null, $p['topic_name'] ?? null, $p['sub_topic_name'] ?? null]);
                                                if (!empty($taxParts)) :
                                                ?>
                                                    <span style="font-size: 12px;"><?php echo esc_html(implode(' • ', $taxParts)); ?></span>
                                                <?php else : ?>
                                                    <span class="cnm-parent-muted" style="font-size: 12px;">Curriculum Core</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (isset($ev['formatted_score']) && $ev['formatted_score'] !== '') : ?>
                                                    <span style="font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html($ev['formatted_score']); ?></span>
                                                <?php elseif (isset($ev['score']) && (float) $ev['score'] > 0) : ?>
                                                    <span style="font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html(round((float) $ev['score'], 1)); ?>%</span>
                                                <?php else : ?>
                                                    <span class="cnm-parent-status-done">Completed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: right;">
                                                <span class="cnm-parent-scope-badge">
                                                    <?php echo esc_html(ucfirst((string) ($ev['category'] ?? 'Academic'))); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- RISE Score Audit Logs View -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <div class="cnm-card" style="width: 100%; padding: 0; overflow: hidden;">
                    <div class="cnm-parent-card-head">
                        <div>
                            <span class="cnm-title-section">RISE SCORE AUDIT LOGS</span>
                            <p class="cnm-text-body cnm-parent-muted" style="margin-top: 4px; font-size: 12px;">Historical student test scores with clear separation of verified vs manual logs.</p>
                        </div>
                    </div>

                    <?php if (empty($test_history)) : ?>
                        <div class="cnm-parent-muted" style="padding: 40px; text-align: center;">
                            No test results logged for this student yet.
                        </div>
                    <?php else : ?>
                        <div style="overflow-x: auto; width: 100%;">
                            <table class="cnm-parent-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Test Name</th>
                                        <th>Syllabus Scope</th>
                                        <th>Score</th>
                                        <th style="text-align: right;">Data Source</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($test_history as $row) : ?>
                                        <tr>
                                            <td style="font-weight: 600;"><?php echo esc_html((string) $row->attemptDate); ?></td>
                                            <td>
                                                <span style="font-weight: 700; display: block; font-size: 14px;" data-no-i18n="1"><?php echo esc_html((string) $row->testName); ?></span>
                                                <span class="cnm-parent-muted" style="font-size: 11px; display: block; margin-top: 2px;">Source: <?php echo esc_html((string) $row->testSource); ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($row->subTopicName)) : ?>
                                                    <span style="font-size: 12px;">Sub-topic: <strong><?php echo esc_html((string) $row->subTopicName); ?></strong></span>
                                                <?php elseif ($row->isManual && $row->testScope === 'full_syllabus') : ?>
                                                    <span style="font-size: 12px;">Scope: <strong>Full Syllabus (<?php echo esc_html((string) $row->subjectStream); ?>)</strong></span>
                                                <?php elseif ($row->isManual && $row->testScope === 'subject_test') : ?>
                                                    <span style="font-size: 12px;">Subject: <strong><?php echo esc_html((string) $row->subjectName); ?></strong></span>
                                                <?php else : ?>
                                                    <span class="cnm-parent-muted" style="font-size: 12px;">General Assessment</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span style="font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html((string) $row->scoreObtained); ?> / <?php echo esc_html((string) $row->maxScoreDisplay); ?></span>
                                                <span class="cnm-parent-score-pct"><?php echo esc_html((string) round((float) $row->scorePercentage, 1)); ?>%</span>
                                            </td>
                                            <td style="text-align: right;">
                                                <?php if ($row->isManual) : ?>
                                                    <span class="cnm-parent-badge-warning">
                                                        Manual Performance Log
                                                    </span>
                                                <?php else : ?>
                                                    <span class="cnm-parent-badge-success">
                                                        Verified Assessment
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Accessible Link Another Child Modal -->
<div id="cnmLinkChildModal" class="cnm-parent-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnmLinkChildModalTitle">
    <div class="cnm-parent-modal-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h2 id="cnmLinkChildModalTitle" style="margin: 0; font-size: 18px;">Link Another Child</h2>
            <button type="button" id="cnmBtnCloseLinkChildModal" class="cnm-parent-action-btn" aria-label="Close Link Child Dialog" style="min-width: 44px; justify-content: center;">&times;</button>
        </div>
        <p class="cnm-parent-muted" style="margin: 0 0 16px; font-size: 13px; line-height: 1.5;">
            Enter your child&rsquo;s verified Parent Share Code from their Profile &amp; Account Hub (e.g., <code>CNM-X8K4M2</code>) to add them to your Parent Portal.
        </p>
        <form id="cnmLinkChildForm" style="display: flex; flex-direction: column; gap: 12px;">
            <div>
                <label for="cnmParentShareCodeInput" style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px;">Student Parent Share Code</label>
                <input type="text" id="cnmParentShareCodeInput" class="cnm-parent-modal-input" name="parent_share_code" required autocomplete="off" placeholder="CNM-XXXXXX" maxlength="64">
            </div>
            <div id="cnmLinkChildError" class="cnm-parent-modal-error" role="alert"></div>
            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px;">
                <button type="button" id="cnmBtnCancelLinkChild" class="cnm-parent-action-btn">Cancel</button>
                <button type="submit" id="cnmBtnSubmitLinkChild" class="cnm-parent-action-btn is-gold">Verify &amp; Link Child</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var parentNonce = <?php echo wp_json_encode($parentRestNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var parentBaseUrl = <?php echo wp_json_encode(home_url('/parent'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var linkEndpoint = <?php echo wp_json_encode(rest_url('cnm-dashboard/v1/parent/link-child'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // 1. Multi-child switcher
    var childSelect = document.getElementById('cnmParentChildSwitcher');
    if (childSelect) {
        childSelect.addEventListener('change', function() {
            var nextId = parseInt(childSelect.value, 10);
            if (nextId > 0) {
                window.location.href = parentBaseUrl + '?child_id=' + encodeURIComponent(String(nextId));
            }
        });
    }

    // 2. Daylight Light Mode toggle (session-only so parent never mutates student usermeta)
    var themeBtn = document.getElementById('cnmParentThemeToggle');
    var themeLabel = document.getElementById('cnmParentThemeLabel');
    function applyParentTheme(theme) {
        var isLight = (theme === 'light');
        document.documentElement.setAttribute('data-cnm-theme', isLight ? 'light' : 'dark');
        if (themeBtn) themeBtn.setAttribute('aria-pressed', isLight ? 'true' : 'false');
        if (themeLabel) themeLabel.textContent = isLight ? 'Dark Mode' : 'Daylight Mode';
        try { window.sessionStorage.setItem('cnm_parent_theme', isLight ? 'light' : 'dark'); } catch (e) {}
    }
    try {
        var savedTheme = window.sessionStorage.getItem('cnm_parent_theme');
        if (savedTheme === 'light' || savedTheme === 'dark') {
            applyParentTheme(savedTheme);
        }
    } catch (e) {}
    if (themeBtn) {
        themeBtn.addEventListener('click', function() {
            var current = document.documentElement.getAttribute('data-cnm-theme');
            applyParentTheme(current === 'light' ? 'dark' : 'light');
        });
    }

    // 3. Printable Weekly Digest
    var printBtn = document.getElementById('cnmBtnPrintParentDigest');
    if (printBtn) {
        printBtn.addEventListener('click', function() {
            window.print();
        });
    }

    // 4. Sidebar section switcher (Weekly Overview <-> RISE Score Logs)
    var navLinks = document.querySelectorAll('.cnm-sidebar-nav .cnm-nav-link[data-target]');
    navLinks.forEach(function(link) {
        link.addEventListener('click', function(e) {
            var target = link.getAttribute('data-target');
            if (!target) return;
            e.preventDefault();
            navLinks.forEach(function(l) { l.classList.remove('active'); });
            link.classList.add('active');
            document.querySelectorAll('.cnm-content-page').forEach(function(pane) {
                pane.style.display = (pane.id === 'page-' + target) ? 'block' : 'none';
            });
        });
    });

    // 5. Accessible Link Another Child Modal (CNMUI.trapFocus + CNMUI.toast)
    var linkModal     = document.getElementById('cnmLinkChildModal');
    var openLinkBtn   = document.getElementById('cnmBtnOpenLinkChildModal');
    var closeLinkBtn  = document.getElementById('cnmBtnCloseLinkChildModal');
    var cancelLinkBtn = document.getElementById('cnmBtnCancelLinkChild');
    var linkForm      = document.getElementById('cnmLinkChildForm');
    var codeInput     = document.getElementById('cnmParentShareCodeInput');
    var linkErrEl     = document.getElementById('cnmLinkChildError');
    var submitLinkBtn = document.getElementById('cnmBtnSubmitLinkChild');
    var releaseTrap   = null;

    function openLinkModal() {
        if (!linkModal) return;
        if (linkErrEl) { linkErrEl.style.display = 'none'; linkErrEl.textContent = ''; }
        linkModal.style.display = 'flex';
        if (window.CNMUI && typeof window.CNMUI.trapFocus === 'function') {
            releaseTrap = window.CNMUI.trapFocus(linkModal);
        }
        if (codeInput) codeInput.focus();
    }

    function closeLinkModal() {
        if (!linkModal) return;
        linkModal.style.display = 'none';
        if (typeof releaseTrap === 'function') {
            releaseTrap();
            releaseTrap = null;
        }
        if (openLinkBtn) openLinkBtn.focus();
    }

    if (openLinkBtn) openLinkBtn.addEventListener('click', openLinkModal);
    if (closeLinkBtn) closeLinkBtn.addEventListener('click', closeLinkModal);
    if (cancelLinkBtn) cancelLinkBtn.addEventListener('click', closeLinkModal);
    if (linkModal) {
        linkModal.addEventListener('click', function(e) {
            if (e.target === linkModal) closeLinkModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && linkModal && linkModal.style.display === 'flex') {
            closeLinkModal();
        }
    });

    if (linkForm) {
        linkForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var code = codeInput ? codeInput.value.trim() : '';
            if (!code) return;
            if (linkErrEl) { linkErrEl.style.display = 'none'; linkErrEl.textContent = ''; }
            if (submitLinkBtn) { submitLinkBtn.disabled = true; submitLinkBtn.textContent = 'Verifying...'; }

            fetch(linkEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': parentNonce
                },
                body: JSON.stringify({ parent_share_code: code })
            })
            .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
            .then(function(res) {
                if (submitLinkBtn) { submitLinkBtn.disabled = false; submitLinkBtn.textContent = 'Verify & Link Child'; }
                if (res.ok && res.data && res.data.success) {
                    if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                        window.CNMUI.toast(res.data.message || 'Child linked successfully!', 'success');
                    }
                    closeLinkModal();
                    var dest = res.data.redirect_url || (parentBaseUrl + '?child_id=' + encodeURIComponent(String(res.data.student_id || '')));
                    window.setTimeout(function() { window.location.href = dest; }, 450);
                } else {
                    var msg = (res.data && (res.data.message || res.data.error)) || 'Could not verify share code.';
                    if (linkErrEl) { linkErrEl.textContent = msg; linkErrEl.style.display = 'block'; }
                    if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                        window.CNMUI.toast(msg, 'error');
                    }
                }
            })
            .catch(function(err) {
                if (submitLinkBtn) { submitLinkBtn.disabled = false; submitLinkBtn.textContent = 'Verify & Link Child'; }
                var msg = 'Network error: ' + err.message;
                if (linkErrEl) { linkErrEl.textContent = msg; linkErrEl.style.display = 'block'; }
            });
        });
    }
});
</script>
