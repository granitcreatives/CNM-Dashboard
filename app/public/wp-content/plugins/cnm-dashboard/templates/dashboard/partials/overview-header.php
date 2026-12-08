<?php
/**
 * Partial: Overview Top Header Bar
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<header class="cnm-header-bar cnm-u-x5e00cd cnm-u-x448b3c cnm-u-x385c0b cnm-u-xef8829 cnm-u-x659013 cnm-u-xfae329 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-x8d0710 cnm-u-x6c85df cnm-u-x6ff034 cnm-u-xa1eb51">
    <div class="cnm-header-left cnm-u-flex cnm-u-items-center cnm-u-x1e4e71 cnm-u-x2cd52a">
        <button id="menu" class="hamburger cnm-u-x121dd7 cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-x6572da cnm-u-x067d8a cnm-u-x5aa9fd cnm-u-x4ef9d2 cnm-u-x8410c9" aria-label="Toggle navigation">☰</button>
        <span id="breadcrumb" class="cnm-u-x309466 cnm-u-font-semi cnm-u-x5aa9fd cnm-u-x93c6e1 cnm-u-x9e7cc8 cnm-u-x9f3798">Workspace / Today</span>
    </div>
    <div class="header-right cnm-header-right cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-xc2bafe">
        <button type="button" class="cnm-header-search-btn cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-u-xc53472 cnm-u-minh-44 cnm-u-xad3f45 cnm-u-xa6c68f cnm-u-x76ed9a cnm-u-x648508 cnm-u-xeefff2 cnm-u-xaf5bb0 cnm-u-x8410c9 cnm-u-x3de000" id="cnmOpenCommandPalette" title="Search">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Search topics or tools...') : 'Search topics or tools...'; ?></span>
        </button>
        <?php if (!empty($switchedStudentId)): ?>
            <span class="sample cnm-u-x3c372a">ADMIN PREVIEW &middot; <?php echo esc_html($dto->userName); ?></span>
        <?php else: ?>
            <span class="sample cnm-header-target-tag cnm-u-iflex cnm-u-items-center cnm-u-x348ff7 cnm-u-xe16747 cnm-u-x716bfb cnm-u-xb08f71 cnm-u-x4b9ce8 cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xcedb2e cnm-u-x4342a5">
                <?php echo esc_html($targetExamLabel); ?>
            </span>
        <?php endif; ?>
        <?php if (function_exists('cnm_render_mode_switcher_html')) { echo cnm_render_mode_switcher_html((int) ($targetStudentId ?? 0), 'header'); } ?>
        <?php if (function_exists('cnm_render_trial_header_pill_html')) { echo cnm_render_trial_header_pill_html((int) ($targetStudentId ?? 0)); } ?>
        <?php $cnmOverviewUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($targetStudentId ?? 0)) : 'en'; if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmOverviewUiLang, 'header'); } ?>
        <div class="cnm-header-dropdown" id="cnmHeaderProgramsDropdown">
            <button type="button" class="cnm-header-programs-btn cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-xc53472 cnm-u-minh-44 cnm-u-x3e542b cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x5aa9fd cnm-u-xeefff2 cnm-u-font-semi cnm-u-x8410c9" id="cnmHeaderProgramsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderProgramsMenu">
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
            <button type="button" class="cnm-header-account-btn cnm-u-iflex cnm-u-items-center cnm-u-x9dfc9a cnm-u-x9ece07 cnm-u-minh-44 cnm-u-x3e542b cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x1a1048 cnm-u-xeefff2 cnm-u-font-semi cnm-u-x8410c9 cnm-u-xc2bafe" id="cnmHeaderAccountBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderAccountMenu" aria-label="Profile" title="Profile">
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
        <a href="<?php echo esc_url(site_url('/logout')); ?>" class="cnm-header-signout-btn cnm-u-iflex cnm-u-items-center cnm-u-x0880e8 cnm-u-xd11d5c cnm-u-minh-44 cnm-u-x3e542b cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x5aa9fd cnm-u-x7a4594 cnm-u-font-semi cnm-u-xbc605c cnm-u-xc2bafe" aria-label="Sign Out" title="Sign Out">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?></span>
        </a>
    </div>
</header>
