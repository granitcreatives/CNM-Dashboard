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
<div class="cnm-card" style="padding: 28px; max-width: 680px; margin: 24px auto;">
    <div style="font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #F2B84B; margin-bottom: 8px;">REFOCUS · Rank Snapshot</div>
    <h2 style="margin: 0 0 8px 0; font-size: 24px; color: #F4F7FC;">Topic readiness assessment</h2>
    <p style="margin: 0 0 18px 0; font-size: 15px; line-height: 1.55; color: #BBC7D8;">
        Rate one chapter at a time. Your ratings help shape your plan.
    </p>
    <div style="display: flex; flex-wrap: wrap; gap: 12px;">
        <a href="<?php echo esc_url($rankSnapshotStandaloneUrl); ?>" class="cnm-btn-primary" style="display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; border-radius: 10px; background: #F2B84B; color: #17120A; font-weight: 700; text-decoration: none;">
            Open Rank Snapshot &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; border-radius: 10px; border: 1px solid #2B3B52; color: #F4F7FC; font-weight: 600; text-decoration: none;">
            REFOCUS Overview
        </a>
    </div>
</div>
