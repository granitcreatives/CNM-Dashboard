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
<div class="cnm-card cnm-p-6 cnm-max-w-md cnm-mx-auto cnm-mt-6">
    <div class="cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-u-text-gold cnm-u-mb-2">REFOCUS · Rank Snapshot</div>
    <h2 class="cnm-mb-2 cnm-fs-3xl cnm-u-color-primary">Topic readiness assessment</h2>
    <p class="cnm-mb-4 cnm-fs-body cnm-leading-normal cnm-text-secondary">
        Rate one chapter at a time. Your ratings help shape your plan.
    </p>
    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
        <a href="<?php echo esc_url($rankSnapshotStandaloneUrl); ?>" class="cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-pad-btn cnm-radius-md cnm-bg-gold cnm-text-gold-ink cnm-u-font-bold cnm-no-underline">
            Open Rank Snapshot &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-pad-btn cnm-radius-md cnm-border cnm-u-color-primary cnm-u-font-semi cnm-no-underline">
            REFOCUS Overview
        </a>
    </div>
</div>
