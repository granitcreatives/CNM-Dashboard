<?php
/**
 * CNM Student OS - Legacy Student Dashboard Shell (Deprecated Redirect Stub)
 *
 * All 33 legacy `#page-*` SPA views previously housed here have been retired
 * in favor of the unified student workspace (`dashboard/overview.php`) and
 * canonical standalone 5R SSR routes (`/dashboard/courses`, `/dashboard/reinforce`,
 * `/dashboard/refocus/*`, `/dashboard/rewire/*`, `/dashboard/rise/*`).
 *
 * Retained solely as a minimal safe fallback in case an unrouted legacy call
 * invokes `App\Controllers\DashboardController::studentIndex()`.
 */

if (!defined('ABSPATH')) {
    exit;
}

$cnmCanonicalDashboardUrl = site_url('/dashboard#today');
?>
<div class="cnm-app-wrapper">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <main id="main-content" class="cnm-main-content cnm-s-p-40px-24px cnm-s-maxw-640px cnm-s-m-0-auto" tabindex="-1">
        <div class="cnm-card cnm-s-p-28px cnm-u-text-center">
            <h1 class="cnm-s-m-0-0-10px cnm-s-fs-20px cnm-u-font-bold">Redirecting to Your Study Workspace</h1>
            <p class="cnm-text-body cnm-s-m-0-0-18px">Opening your unified CNM Student Dashboard.</p>
            <a href="<?php echo esc_url($cnmCanonicalDashboardUrl); ?>" class="cnm-btn cnm-btn-primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-p-0-20px cnm-s-td-none">
                Open Student Workspace &rarr;
            </a>
        </div>
    </main>
</div>
<script>
(function() {
    var target = <?php echo wp_json_encode($cnmCanonicalDashboardUrl); ?>;
    if (target && window.location && typeof window.location.replace === 'function') {
        window.location.replace(target);
    }
})();
</script>
