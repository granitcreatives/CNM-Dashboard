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
<div class="cnm-card" style="padding: 28px; max-width: 680px; margin: 24px auto;">
    <div style="font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #F2B84B; margin-bottom: 8px;">REFOCUS · 90-Day Blueprint</div>
    <h2 style="margin: 0 0 8px 0; font-size: 24px; color: #F4F7FC;">Your next 90 days</h2>
    <p style="margin: 0 0 18px 0; font-size: 15px; line-height: 1.55; color: #BBC7D8;">
        A realistic direction connecting your topic assessments, priorities, and weekly study availability.
    </p>
    <div style="display: flex; flex-wrap: wrap; gap: 12px;">
        <a href="<?php echo esc_url($blueprintStandaloneUrl); ?>" class="cnm-btn-primary" style="display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; border-radius: 10px; background: #F2B84B; color: #17120A; font-weight: 700; text-decoration: none;">
            Open 90-Day Blueprint &rarr;
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; border-radius: 10px; border: 1px solid #2B3B52; color: #F4F7FC; font-weight: 600; text-decoration: none;">
            REFOCUS Overview
        </a>
    </div>
</div>
