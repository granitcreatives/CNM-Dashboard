<?php
/**
 * Admin View: Beta Operations & Administration Dashboard
 *
 * Provides Beta cohort management, student feedback review, system diagnostics error monitoring,
 * and automated Beta Review Report generation.
 */
$betaApiUrl = esc_url(get_rest_url(null, 'cnm-dashboard/v2/admin/beta-stats'));
$betaNonce  = wp_create_nonce('wp_rest');
$activeTab  = 'beta';
include __DIR__ . '/nav-header.php';
?>
<div class="cnm-beta-admin-wrapper cnm-p-6">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-6">
        <div>
            <h1 class="cnm-fs-3xl cnm-u-font-bold cnm-text-primary cnm-u-m-0">🚀 Beta Operations & Analytics</h1>
            <p class="cnm-fs-md cnm-text-secondary cnm-mt-1">Closed Beta cohort management, student feedback, and production error diagnostics</p>
        </div>
        <button class="cnm-btn cnm-btn--primary" id="cnmGenerateReportBtn">
            📄 Generate Beta Review Report
        </button>
    </div>

    <!-- Stats Counter Grid -->
    <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-4 cnm-u-mb-6">
        <div class="cnm-card cnm-p-4">
            <span class="cnm-label-small">TOTAL STUDENTS</span>
            <div id="statTotalStudents" class="cnm-fs-4xl cnm-u-font-bold cnm-text-gold">--</div>
        </div>
        <div class="cnm-card cnm-p-4">
            <span class="cnm-label-small">FEEDBACK SUBMISSIONS</span>
            <div id="statTotalFeedback" class="cnm-fs-4xl cnm-u-font-bold cnm-u-color-emerald">--</div>
        </div>
        <div class="cnm-card cnm-p-4">
            <span class="cnm-label-small">ERRORS LOGGED</span>
            <div id="statTotalErrors" class="cnm-fs-4xl cnm-u-font-bold cnm-text-error">--</div>
        </div>
        <div class="cnm-card cnm-p-4">
            <span class="cnm-label-small">CLOSED BETA COHORT</span>
            <div class="cnm-fs-4xl cnm-u-font-bold cnm-text-purple">Alpha/Beta-1</div>
        </div>
    </div>

    <!-- Two-Column Feed Grid -->
    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-6">
        <!-- Recent Student Feedback -->
        <div class="cnm-card cnm-p-5">
            <div class="cnm-card-header cnm-mb-3">
                <span class="cnm-title-section">💬 Recent Student Feedback</span>
                <span class="cnm-label-small cnm-text-gold">Live Feed</span>
            </div>
            <div id="cnmFeedbackList" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                <div class="cnm-text-body cnm-text-muted">Loading feedback...</div>
            </div>
        </div>

        <!-- Recent Diagnostics & Errors -->
        <div class="cnm-card cnm-p-5">
            <div class="cnm-card-header cnm-mb-3">
                <span class="cnm-title-section">⚠️ Error Monitoring Diagnostics</span>
                <span class="cnm-label-small cnm-text-error">System Log</span>
            </div>
            <div id="cnmErrorList" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                <div class="cnm-text-body cnm-text-muted">Loading system diagnostics...</div>
            </div>
        </div>
    </div>
</div>

<div id="cnm-beta-bootstrap"
     hidden
     data-nonce="<?php echo esc_attr($betaNonce); ?>"
     data-api-base="<?php echo esc_attr(get_rest_url(null, 'cnm-dashboard/v2')); ?>"></div>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-modules.js', 'cnm-admin-modules');
}
?>
