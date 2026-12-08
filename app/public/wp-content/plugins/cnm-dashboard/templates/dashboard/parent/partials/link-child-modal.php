<?php
/**
 * Parent Portal Partial: Accessible 2-Step Link Another Child Modal
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="cnmLinkChildModal" class="cnm-parent-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnmLinkChildModalTitle">
    <div class="cnm-parent-modal-card">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
            <h2 id="cnmLinkChildModalTitle" class="cnm-parent-section-title"><?php echo cnm_esc_t('Link Another Child', $activeLang); ?></h2>
            <button type="button" id="cnmBtnCloseLinkChildModal" class="cnm-parent-action-btn" aria-label="<?php echo cnm_esc_t('Close Link Child Dialog', $activeLang); ?>">&times;</button>
        </div>
        <p class="cnm-parent-section-sub">
            <?php echo cnm_esc_t('Enter your child’s single-use Share Code from Settings → Privacy ("Who can see my data"). Your child will confirm approval in their account.', $activeLang); ?>
        </p>
        <form id="cnmLinkChildForm" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <div class="cnm-parent-form-field">
                <label for="cnmParentShareCodeInput" class="cnm-parent-form-label"><?php echo cnm_esc_t('Student Single-Use Share Code', $activeLang); ?></label>
                <input type="text" id="cnmParentShareCodeInput" class="cnm-parent-modal-input" name="parent_share_code" required autocomplete="off" placeholder="CNM-XXXXXX" maxlength="64">
            </div>
            <div class="cnm-parent-form-field">
                <label for="cnmParentRelSelect" class="cnm-parent-form-label"><?php echo cnm_esc_t('Relationship', $activeLang); ?></label>
                <select id="cnmParentRelSelect" name="relationship_type" class="cnm-parent-modal-input">
                    <option value="Parent"><?php echo cnm_esc_t('Parent', $activeLang); ?></option>
                    <option value="Mother"><?php echo cnm_esc_t('Mother', $activeLang); ?></option>
                    <option value="Father"><?php echo cnm_esc_t('Father', $activeLang); ?></option>
                    <option value="Guardian"><?php echo cnm_esc_t('Legal Guardian', $activeLang); ?></option>
                </select>
            </div>
            <div id="cnmLinkChildError" class="cnm-parent-modal-error" role="alert"></div>
            <div class="cnm-parent-toolbar-group">
                <button type="button" id="cnmBtnCancelLinkChild" class="cnm-parent-action-btn"><?php echo cnm_esc_t('Cancel', $activeLang); ?></button>
                <button type="submit" id="cnmBtnSubmitLinkChild" class="cnm-parent-action-btn is-gold"><?php echo cnm_esc_t('Send Link Request', $activeLang); ?></button>
            </div>
        </form>
    </div>
</div>
