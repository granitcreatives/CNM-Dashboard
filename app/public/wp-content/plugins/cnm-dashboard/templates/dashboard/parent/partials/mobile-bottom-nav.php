<?php
/**
 * Parent Portal Partial: Mobile Bottom Navigation Bar (<= 768px, >= 44px targets)
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<nav class="cnm-parent-bottom-nav cnm-parent-no-print" id="cnmParentMobileNav" aria-label="<?php echo esc_attr(cnm_t('Mobile Parent Navigation', $activeLang)); ?>">
    <button type="button" class="cnm-parent-bottom-btn is-active" data-target="dashboard" aria-current="page">
        <span><?php echo esc_html(cnm_t('Overview', $activeLang)); ?></span>
    </button>
    <button type="button" class="cnm-parent-bottom-btn" data-target="rise-score">
        <span><?php echo esc_html(cnm_t('Scores', $activeLang)); ?></span>
    </button>
    <button type="button" class="cnm-parent-bottom-btn" data-target="actions">
        <span><?php echo esc_html(cnm_t('Mentor', $activeLang)); ?></span>
    </button>
    <button type="button" class="cnm-parent-bottom-btn" data-target="billing">
        <span><?php echo esc_html(cnm_t('Invoices', $activeLang)); ?></span>
    </button>
    <button type="button" class="cnm-parent-bottom-btn" data-target="alerts">
        <span><?php echo esc_html(cnm_t('Alerts', $activeLang)); ?></span>
    </button>
</nav>
