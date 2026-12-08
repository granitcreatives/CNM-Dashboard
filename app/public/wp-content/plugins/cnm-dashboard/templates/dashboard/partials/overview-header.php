<?php
/**
 * Partial: Overview Top Header Bar
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<header class="cnm-header-bar cnm-s-h-56px cnm-s-minh-56px cnm-s-bb-1px-solid-surface-border cnm-s-bg-rgba-7-14-27-0p85 cnm-s-bf-blur-12px cnm-s-wkbf-blur-12px cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-s-p-0-24px cnm-s-pos-sticky cnm-s-top-0 cnm-s-z-100">
    <div class="cnm-header-left cnm-u-flex cnm-u-items-center cnm-s-g-14px cnm-s-minw-0">
        <button id="menu" class="hamburger cnm-s-minw-44px cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-bg-transparent cnm-s-b-none cnm-s-c-ink-soft cnm-s-fs-20px cnm-u-cursor-pointer" aria-label="Toggle navigation">☰</button>
        <span id="breadcrumb" class="cnm-s-fs-13p5px cnm-u-font-semi cnm-s-c-ink-soft cnm-s-ws-nowrap cnm-s-ov-hidden cnm-s-text-overflow-ellipsis">Workspace / Today</span>
    </div>
    <div class="header-right cnm-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-shrink-0">
        <button type="button" class="cnm-header-search-btn cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-s-p-6px-14px cnm-u-minh-44 cnm-s-bg-rgba-17-26-43-0p85 cnm-s-b-1px-solid-surface-border cnm-s-rad-8px cnm-u-color-muted cnm-s-fs-13px cnm-s-fw-500 cnm-u-cursor-pointer cnm-s-tr-all-0p15s-ease" id="cnmOpenCommandPalette" title="Search">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Search topics or tools...') : 'Search topics or tools...'; ?></span>
        </button>
        <?php if (!empty($switchedStudentId)): ?>
            <span class="sample cnm-s-c-gold">ADMIN PREVIEW &middot; <?php echo esc_html($dto->userName); ?></span>
        <?php else: ?>
            <span class="sample cnm-header-target-tag cnm-u-iflex cnm-u-items-center cnm-s-p-4px-10px cnm-s-bg-rgba-242-184-75-0p12 cnm-s-b-1px-solid-rgba-242-184-75-0p3 cnm-s-rad-6px cnm-u-text-gold cnm-s-fs-11px cnm-s-fw-800 cnm-s-ls-0p06em cnm-s-tt-uppercase">
                <?php echo esc_html($targetExamLabel); ?>
            </span>
        <?php endif; ?>
        <?php if (function_exists('cnm_render_mode_switcher_html')) { echo cnm_render_mode_switcher_html((int) ($targetStudentId ?? 0), 'header'); } ?>
        <?php if (function_exists('cnm_render_trial_header_pill_html')) { echo cnm_render_trial_header_pill_html((int) ($targetStudentId ?? 0)); } ?>
        <?php $cnmOverviewUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($targetStudentId ?? 0)) : 'en'; if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmOverviewUiLang, 'header'); } ?>
        <div class="cnm-header-dropdown" id="cnmHeaderProgramsDropdown">
            <button type="button" class="cnm-header-programs-btn cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-p-6px-14px cnm-u-minh-44 cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-s-c-ink-soft cnm-s-fs-13px cnm-u-font-semi cnm-u-cursor-pointer" id="cnmHeaderProgramsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderProgramsMenu">
                <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Programs') : 'Programs'; ?></span>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="cnm-header-dropdown-menu" id="cnmHeaderProgramsMenu" role="menu" hidden>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"><span>Learn</span><span class="cnm-header-dropdown-item-sub">RECONNECT</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"><span>Practice</span><span class="cnm-header-dropdown-item-sub">REINFORCE</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>"><span>Strategy</span><span class="cnm-header-dropdown-item-sub">REFOCUS</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"><span>Mindset</span><span class="cnm-header-dropdown-item-sub">REWIRE</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"><span>Exam Testing</span><span class="cnm-header-dropdown-item-sub">RISE</span></a>
                <div class="cnm-header-dropdown-divider" role="separator"></div>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span>All My Programs</span><span aria-hidden="true">&rarr;</span></a>
            </div>
        </div>
        <div class="cnm-header-dropdown" id="cnmHeaderAccountDropdown">
            <button type="button" class="cnm-header-account-btn cnm-u-iflex cnm-u-items-center cnm-s-g-7px cnm-s-p-5px-12px cnm-u-minh-44 cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-u-color-primary cnm-s-fs-13px cnm-u-font-semi cnm-u-cursor-pointer cnm-u-shrink-0" id="cnmHeaderAccountBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderAccountMenu" aria-label="Profile" title="Profile">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span class="cnm-header-account-label"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Profile') : 'Profile'; ?></span>
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="cnm-header-dropdown-menu" id="cnmHeaderAccountMenu" role="menu" hidden>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile')); ?>"><span>My Profile &amp; Account</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span>My 5R Programs &amp; Receipts</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=overview#cnmAccountOnboardingCard')); ?>"><span>6-Step Onboarding Progress</span></a>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/settings')); ?>"><span>Settings &amp; Preferences</span></a>
                <div class="cnm-header-dropdown-divider" role="separator"></div>
                <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/logout')); ?>"><span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?></span></a>
            </div>
        </div>
        <a href="<?php echo esc_url(site_url('/logout')); ?>" class="cnm-header-signout-btn cnm-u-iflex cnm-u-items-center cnm-s-g-5px cnm-s-p-6px-12px cnm-u-minh-44 cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-s-c-ink-soft cnm-s-fs-12px cnm-u-font-semi cnm-s-td-none cnm-u-shrink-0" aria-label="Sign Out" title="Sign Out">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?></span>
        </a>
    </div>
</header>
