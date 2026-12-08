<?php
/**
 * Admin Overview Partial: Flight Deck Masthead, Alerts & Active Impersonation Bar
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- ZONE 1: Flight Deck Masthead (No duplicate Sign Out — nav-header.php owns sole Sign Out) -->
<div class="cnm-adm-ov-page-header">
    <div class="cnm-adm-ov-title-group">
        <div class="cnm-lab-eyebrow">
            <span class="cnm-lab-live-dot" aria-hidden="true"></span>
            <span>CNM SYSTEM LABS // FOUNDER &amp; 5R RANK ENGINEERING FLIGHT DECK</span>
        </div>
        <h1 class="cnm-adm-ov-title">Scholar &amp; 5R Engine Command</h1>
        <p class="cnm-adm-ov-subtitle">Real-time operational KPIs, SQL-indexed 5R scholar CRM, 360&deg; dossiers, and intake governance.</p>
    </div>
    <div class="cnm-adm-ov-header-actions">
        <?php if ($switchedStudentId > 0): ?>
            <a href="<?php echo esc_url(home_url('/dashboard')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Open Scholar Lab &#8599;</a>
        <?php endif; ?>
        <a
            href="<?php echo esc_url(add_query_arg(array_merge($paginationBaseArgs, ['refresh_kpis' => '1']), home_url('/admin'))); ?>"
            class="cnm-adm-btn cnm-adm-btn-ghost"
            title="Refresh cached KPI rollups"
        >&#8635; Refresh KPIs</a>
        <button
            type="button"
            class="cnm-adm-btn cnm-adm-btn-ghost"
            onclick="document.getElementById('cnm-os-cmdk-trigger')?.click()"
        >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Command Palette</span>
            <kbd class="cnm-ov-kbd">Ctrl+K</kbd>
        </button>
        <button
            type="button"
            id="cnm-btn-open-provision-drawer"
            class="cnm-adm-btn cnm-adm-btn-primary"
            onclick="window.cnmOpenProvisionDrawer(this)"
        >+ Enroll Scholar</button>
    </div>
</div>

<!-- Feedback Banners & Active Impersonation Governance Bar -->
<?php if ($success_msg !== ''): ?>
    <div class="cnm-adm-ov-alert is-success" role="status">
        <span>&#10003; <?php echo esc_html($success_msg); ?></span>
    </div>
<?php endif; ?>
<?php if ($error_msg !== ''): ?>
    <div class="cnm-adm-ov-alert is-error" role="alert">
        <span>&#10007; <?php echo esc_html($error_msg); ?></span>
    </div>
<?php endif; ?>

<?php if ($switchedStudentId > 0): ?>
    <div class="cnm-adm-ov-impersonation-bar" role="region" aria-label="Active student impersonation session">
        <div class="cnm-adm-ov-impersonation-info">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>
            <span>
                Viewing as Student:
                <strong><?php echo esc_html($switchedNameDisplay !== '' ? $switchedNameDisplay : ('Student #' . $switchedStudentId)); ?></strong>
                <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $switchedStudentId; ?></span>
                <?php if ($switchedClassDisplay !== '' || $switchedExamDisplay !== ''): ?>
                    <span class="cnm-badge is-exam">
                        <?php echo esc_html(trim($switchedClassDisplay . ($switchedClassDisplay !== '' && $switchedExamDisplay !== '' ? ' · ' : '') . $switchedExamDisplay)); ?>
                    </span>
                <?php endif; ?>
            </span>
        </div>
        <div class="cnm-adm-ov-header-actions">
            <a href="<?php echo esc_url(home_url('/dashboard')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Open Student Dashboard &#8599;</a>
            <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                <input type="hidden" name="student_id" value="0">
                <button type="submit" class="cnm-adm-btn cnm-adm-btn-primary">Exit Switched View</button>
            </form>
        </div>
    </div>
<?php endif; ?>
