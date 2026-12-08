<?php
/**
 * Partial: Overview Top Header Bar
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<header class="cnm-header-bar cnm-h-avatar-lg cnm-min-h-input cnm-border-b cnm-bg-backdrop cnm-blur-sm cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-px-6 cnm-sticky cnm-top-0 cnm-z-50">
    <div class="cnm-header-left cnm-u-flex cnm-u-items-center cnm-gap-3 cnm-min-w-0">
        <button id="menu" class="hamburger cnm-min-w-touch cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-bg-transparent cnm-border-none cnm-text-secondary cnm-fs-2xl cnm-u-cursor-pointer" aria-label="<?php echo esc_attr(cnm_t('Toggle navigation')); ?>">☰</button>
        <span id="breadcrumb" class="cnm-fs-md cnm-u-font-semi cnm-text-secondary cnm-nowrap cnm-overflow-hidden cnm-ellipsis"><?php echo esc_html(cnm_t('Workspace / Today')); ?></span>
    </div>
    <div class="header-right cnm-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-shrink-0">
        <button type="button" class="cnm-header-search-btn cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-pad-btn-sm cnm-u-minh-44 cnm-bg-backdrop cnm-border cnm-radius-ctrl cnm-u-color-muted cnm-fs-md cnm-fw-medium cnm-u-cursor-pointer cnm-transition" id="cnmOpenCommandPalette" title="<?php echo esc_attr(cnm_t('Search')); ?>">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span><?php echo esc_html(cnm_t('Search topics or tools...')); ?></span>
        </button>
        <?php if (!empty($switchedStudentId)): ?>
            <span class="sample cnm-text-gold">ADMIN PREVIEW &middot; <?php echo esc_html($dto->userName); ?></span>
        <?php else: ?>
            <span class="sample cnm-header-target-tag cnm-u-iflex cnm-u-items-center cnm-pad-chip cnm-bg-gold-soft cnm-border-gold cnm-radius-sm cnm-u-text-gold cnm-fs-xs cnm-fw-extrabold cnm-tracking-wider cnm-uppercase">
                <?php echo esc_html($targetExamLabel); ?>
            </span>
        <?php endif; ?>
        <?php if (function_exists('cnm_render_mode_switcher_html')) { echo cnm_render_mode_switcher_html((int) ($targetStudentId ?? 0), 'header'); } ?>
        <?php if (function_exists('cnm_render_trial_header_pill_html')) { echo cnm_render_trial_header_pill_html((int) ($targetStudentId ?? 0)); } ?>
        <?php $cnmOverviewUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($targetStudentId ?? 0)) : 'en'; if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmOverviewUiLang, 'header'); } ?>
        <div class="cnm-header-dropdown" id="cnmHeaderProgramsDropdown">
            <button type="button" class="cnm-header-programs-btn cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-pad-btn-sm cnm-u-minh-44 cnm-bg-card cnm-border cnm-radius-ctrl cnm-text-secondary cnm-fs-md cnm-u-font-semi cnm-u-cursor-pointer" id="cnmHeaderProgramsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderProgramsMenu">
                <span><?php echo esc_html(cnm_t('Programs')); ?></span>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="cnm-header-dropdown-menu" id="cnmHeaderProgramsMenu" role="menu" hidden>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"><span><?php echo esc_html(cnm_t('Learn')); ?></span><span class="cnm-header-dropdown-item-sub">RECONNECT</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"><span><?php echo esc_html(cnm_t('Practice')); ?></span><span class="cnm-header-dropdown-item-sub">REINFORCE</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>"><span><?php echo esc_html(cnm_t('Strategy')); ?></span><span class="cnm-header-dropdown-item-sub">REFOCUS</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"><span><?php echo esc_html(cnm_t('Mindset')); ?></span><span class="cnm-header-dropdown-item-sub">REWIRE</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"><span><?php echo esc_html(cnm_t('Exam Testing')); ?></span><span class="cnm-header-dropdown-item-sub">RISE</span></a>
                <div class="cnm-header-dropdown-divider" role="separator"></div>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span><?php echo esc_html(cnm_t('All My Programs')); ?></span><span aria-hidden="true">&rarr;</span></a>
            </div>
        </div>
        <div class="cnm-header-dropdown" id="cnmHeaderAccountDropdown">
            <button type="button" class="cnm-header-account-btn cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-pad-chip cnm-u-minh-44 cnm-bg-card cnm-border cnm-radius-ctrl cnm-u-color-primary cnm-fs-md cnm-u-font-semi cnm-u-cursor-pointer cnm-u-shrink-0" id="cnmHeaderAccountBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderAccountMenu" aria-label="<?php echo esc_attr(cnm_t('Profile')); ?>" title="<?php echo esc_attr(cnm_t('Profile')); ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span class="cnm-header-account-label"><?php echo esc_html(cnm_t('Profile')); ?></span>
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="cnm-header-dropdown-menu" id="cnmHeaderAccountMenu" role="menu" hidden>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile')); ?>"><span><?php echo esc_html(cnm_t('My Profile & Account')); ?></span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span><?php echo esc_html(cnm_t('My 5R Programs & Receipts')); ?></span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=overview#cnmAccountOnboardingCard')); ?>"><span><?php echo esc_html(cnm_t('6-Step Onboarding Progress')); ?></span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/settings')); ?>"><span><?php echo esc_html(cnm_t('Settings & Preferences')); ?></span></a>
                <div class="cnm-header-dropdown-divider" role="separator"></div>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/logout')); ?>"><span><?php echo esc_html(cnm_t('Sign Out')); ?></span></a>
            </div>
        </div>
        <a href="<?php echo esc_url(site_url('/logout')); ?>" class="cnm-header-signout-btn cnm-u-iflex cnm-u-items-center cnm-gap-1 cnm-pad-btn-sm cnm-u-minh-44 cnm-bg-card cnm-border cnm-radius-ctrl cnm-text-secondary cnm-fs-sm cnm-u-font-semi cnm-no-underline cnm-u-shrink-0" aria-label="<?php echo esc_attr(cnm_t('Sign Out')); ?>" title="<?php echo esc_attr(cnm_t('Sign Out')); ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span><?php echo esc_html(cnm_t('Sign Out')); ?></span>
        </a>
    </div>
</header>
