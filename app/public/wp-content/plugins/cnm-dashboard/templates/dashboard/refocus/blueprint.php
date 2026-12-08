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
<div class="cnm-card cnm-u-x263cc9 cnm-u-x196a6e cnm-u-x639630">
    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x7aa761 cnm-u-x4342a5 cnm-u-x4b9ce8 cnm-u-mb-2">REFOCUS · 90-Day Blueprint</div>
    <h2 class="cnm-u-xee3d77 cnm-u-x7f0901 cnm-u-x1a1048">Your next 90 days</h2>
    <p class="cnm-u-x3ce47d cnm-u-xf11276 cnm-u-xc9e8b9 cnm-u-x5aa9fd">
        A realistic direction connecting your topic assessments, priorities, and weekly study availability.
    </p>
    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
        <a href="<?php echo esc_url($blueprintStandaloneUrl); ?>" class="cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-x420aab cnm-u-xac93c0 cnm-u-x0f094d cnm-u-font-bold cnm-u-xbc605c">
            Open 90-Day Blueprint &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-x420aab cnm-u-xe0a50d cnm-u-x1a1048 cnm-u-font-semi cnm-u-xbc605c">
            REFOCUS Overview
        </a>
    </div>
</div>
