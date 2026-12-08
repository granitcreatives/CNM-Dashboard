<?php
/**
 * Legacy SPA container alias for `#refocus-blueprint`.
 *
 * 90-Day Blueprint now renders on its standalone REFOCUS route `/dashboard/refocus/blueprint`
 * while retaining `#refocus-blueprint` as a working alias (`assets/js/app.js` routes
 * `#refocus-blueprint` directly to `/dashboard/refocus/blueprint`, and this fallback
 * card provides a direct accessible link if JavaScript navigation has not redirected yet).
 */
if (!defined('ABSPATH')) {
    exit;
}

$blueprintStandaloneUrl = site_url('/dashboard/refocus/blueprint');
if (!empty($_GET['student_id'])) {
    $blueprintStandaloneUrl = add_query_arg('student_id', (int) $_GET['student_id'], $blueprintStandaloneUrl);
} elseif (!empty($_GET['target_student_id'])) {
    $blueprintStandaloneUrl = add_query_arg('target_student_id', (int) $_GET['target_student_id'], $blueprintStandaloneUrl);
}
?>
<div class="cnm-card cnm-p-6 cnm-max-w-md cnm-mx-auto cnm-mt-6">
    <div class="cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-u-text-gold cnm-u-mb-2">REFOCUS · 90-Day Blueprint</div>
    <h2 class="cnm-mb-2 cnm-fs-3xl cnm-u-color-primary">Your next 90 days</h2>
    <p class="cnm-mb-4 cnm-fs-body cnm-leading-normal cnm-text-secondary">
        A realistic direction connecting your topic assessments, priorities, and weekly study availability.
    </p>
    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
        <a href="<?php echo esc_url($blueprintStandaloneUrl); ?>" class="cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-pad-btn cnm-radius-md cnm-bg-gold cnm-text-gold-ink cnm-u-font-bold cnm-no-underline">
            Open 90-Day Blueprint &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-pad-btn cnm-radius-md cnm-border cnm-u-color-primary cnm-u-font-semi cnm-no-underline">
            REFOCUS Overview
        </a>
    </div>
</div>
