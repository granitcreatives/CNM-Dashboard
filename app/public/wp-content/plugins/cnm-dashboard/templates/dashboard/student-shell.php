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
    <main id="main-content" class="cnm-main-content" tabindex="-1" style="padding: 40px 24px; max-width: 640px; margin: 0 auto;">
        <div class="cnm-card" style="padding: 28px; text-align: center;">
            <h1 style="margin: 0 0 10px; font-size: 20px; font-weight: 700;">Redirecting to Your Study Workspace</h1>
            <p class="cnm-text-body" style="margin: 0 0 18px;">Opening your unified CNM Student Dashboard.</p>
            <a href="<?php echo esc_url($cnmCanonicalDashboardUrl); ?>" class="cnm-btn cnm-btn-primary" style="min-height: 44px; display: inline-flex; align-items: center; justify-content: center; padding: 0 20px; text-decoration: none;">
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
