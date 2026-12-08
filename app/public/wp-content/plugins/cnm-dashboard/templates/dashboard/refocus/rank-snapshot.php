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
<div class="cnm-card cnm-s-p-28px cnm-s-maxw-680px cnm-s-m-24px-auto">
    <div class="cnm-s-fs-12px cnm-u-font-bold cnm-s-ls-0p08em cnm-s-tt-uppercase cnm-u-text-gold cnm-u-mb-2">REFOCUS · Rank Snapshot</div>
    <h2 class="cnm-s-m-0-0-8px-0 cnm-s-fs-24px cnm-u-color-primary">Topic readiness assessment</h2>
    <p class="cnm-s-m-0-0-18px-0 cnm-s-fs-15px cnm-s-lh-1p55 cnm-s-c-ink-soft">
        Rate one chapter at a time. Your ratings help shape your plan.
    </p>
    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-3">
        <a href="<?php echo esc_url($rankSnapshotStandaloneUrl); ?>" class="cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-s-p-10px-18px cnm-s-rad-10px cnm-s-bg-gold cnm-s-c-gold-ink cnm-u-font-bold cnm-s-td-none">
            Open Rank Snapshot &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-s-p-10px-18px cnm-s-rad-10px cnm-s-b-1px-solid-surface-border-mid cnm-u-color-primary cnm-u-font-semi cnm-s-td-none">
            REFOCUS Overview
        </a>
    </div>
</div>
