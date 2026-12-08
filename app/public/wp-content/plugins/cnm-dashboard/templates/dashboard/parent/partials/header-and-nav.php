<?php
/**
 * Parent Portal Partial: Sidebar Navigation & Top Toolbar Header
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<aside class="cnm-sidebar" id="cnmSidebar">
    <div class="cnm-sidebar-brand">
        <span class="cnm-brand-logo" data-no-i18n="1">CNM SYSTEM LABS</span>
        <span class="cnm-brand-sub"><?php echo esc_html(cnm_t('PARENT PORTAL', $activeLang)); ?></span>
    </div>
    <div class="cnm-sidebar-brand-collapsed" data-no-i18n="1">CNM</div>

    <nav class="cnm-sidebar-nav" aria-label="<?php echo esc_attr(cnm_t('Parent Portal Navigation', $activeLang)); ?>">
        <a href="#page-dashboard" class="cnm-nav-link active" data-target="dashboard" aria-current="page">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Weekly Overview', $activeLang)); ?></span>
        </a>
        <a href="#page-rise-score" class="cnm-nav-link" data-target="rise-score">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Academic & Score Logs', $activeLang)); ?></span>
        </a>
        <a href="#page-actions" class="cnm-nav-link" data-target="actions">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Mentor & PTM', $activeLang)); ?></span>
        </a>
        <a href="#page-billing" class="cnm-nav-link" data-target="billing">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"></rect><line x1="2" y1="10" x2="22" y2="10"></line></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Plans & GST Invoices', $activeLang)); ?></span>
        </a>
        <a href="#page-alerts" class="cnm-nav-link" data-target="alerts">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Digests & Alerts', $activeLang)); ?></span>
        </a>
        <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-nav-link cnm-logout-link">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            <span class="cnm-nav-label"><?php echo esc_html(cnm_t('Logout', $activeLang)); ?></span>
        </a>
    </nav>

    <div class="cnm-sidebar-bottom-card">
        <span class="cnm-rank-engine-title"><?php echo esc_html(cnm_t('Student Readiness', $activeLang)); ?></span>
        <span class="cnm-rank-engine-sub"><?php echo esc_html(cnm_t('Read-Only Parent Scope', $activeLang)); ?></span>
        <div class="cnm-rank-engine-stats">
            <span><?php echo esc_html(cnm_t('Readiness', $activeLang)); ?></span>
            <span><?php echo $dto->readinessUnlocked ? esc_html((string) $dto->readinessScore) . '%' : esc_html(cnm_t('Calibrating', $activeLang)); ?></span>
        </div>
        <div class="cnm-progress-bar">
            <?php $readinessPct = $dto->readinessUnlocked ? max(0, min(100, (int) round((float) $dto->readinessScore))) : 0; ?>
            <div class="cnm-progress-fill cnm-u-w-full" data-pct="<?php echo (int) $readinessPct; ?>"></div>
        </div>
    </div>
</aside>
