<?php
/**
 * Legacy SPA container alias for `#refocus-rank-snapshot`.
 *
 * Rank Snapshot now renders on its standalone REFOCUS route `/dashboard/refocus/rank-snapshot`
 * while retaining `#refocus-rank-snapshot` as a working alias (`assets/js/app.js` routes
 * `#refocus-rank-snapshot` directly to `/dashboard/refocus/rank-snapshot`, and this fallback
 * card provides a direct accessible link if JavaScript navigation has not redirected yet).
 */
if (!defined('ABSPATH')) {
    exit;
}

$rankSnapshotStandaloneUrl = site_url('/dashboard/refocus/rank-snapshot');
if (!empty($_GET['student_id'])) {
    $rankSnapshotStandaloneUrl = add_query_arg('student_id', (int) $_GET['student_id'], $rankSnapshotStandaloneUrl);
} elseif (!empty($_GET['target_student_id'])) {
    $rankSnapshotStandaloneUrl = add_query_arg('target_student_id', (int) $_GET['target_student_id'], $rankSnapshotStandaloneUrl);
}
?>
<div class="cnm-card cnm-u-x263cc9 cnm-u-x196a6e cnm-u-x639630">
    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x7aa761 cnm-u-x4342a5 cnm-u-x4b9ce8 cnm-u-mb-2">REFOCUS · Rank Snapshot</div>
    <h2 class="cnm-u-xee3d77 cnm-u-x7f0901 cnm-u-x1a1048">Topic readiness assessment</h2>
    <p class="cnm-u-x3ce47d cnm-u-xf11276 cnm-u-xc9e8b9 cnm-u-x5aa9fd">
        Rate one chapter at a time. Your ratings help shape your plan.
    </p>
    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
        <a href="<?php echo esc_url($rankSnapshotStandaloneUrl); ?>" class="cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-x420aab cnm-u-xac93c0 cnm-u-x0f094d cnm-u-font-bold cnm-u-xbc605c">
            Open Rank Snapshot &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-x420aab cnm-u-xe0a50d cnm-u-x1a1048 cnm-u-font-semi cnm-u-xbc605c">
            REFOCUS Overview
        </a>
    </div>
</div>
