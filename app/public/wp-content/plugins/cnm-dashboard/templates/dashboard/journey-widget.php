<?php
/**
 * Component: Journey Widget
 * 
 * Displays the last 5 high/critical importance Journey events for the student dashboard homepage.
 * Loaded via AJAX from the REST API to avoid blocking page render.
 * 
 * Variables available:
 *  - $dto: DashboardDTO
 */
$studentId = $dto->studentId ?? 0;
$journeyApiUrl = esc_url(get_rest_url(null, 'cnm-dashboard/v1/journey/recent'));
$journeyNonce  = wp_create_nonce('wp_rest');
?>
<div class="cnm-card cnm-journey-widget" id="journeyWidget" aria-label="My Journey Timeline">
    <!-- Header -->
    <div class="cnm-card-header">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span class="cnm-journey-icon-header">📍</span>
            <span class="cnm-title-section">My Journey</span>
        </div>
        <span class="cnm-label-small cnm-text-gold cnm-opacity-0 cnm-transition-opacity" id="journeyWidgetBadge">Loading...</span>
    </div>

    <!-- Category Filter Pills -->
    <div class="cnm-journey-filter-pills" id="journeyFilterPills" role="tablist" aria-label="Filter journey by category">
        <button class="cnm-pill cnm-pill--active" data-category="all" role="tab" aria-selected="true">All</button>
        <button class="cnm-pill" data-category="academic" role="tab">📘 Academic</button>
        <button class="cnm-pill" data-category="routine" role="tab">⏰ Routine</button>
        <button class="cnm-pill" data-category="growth" role="tab">📈 Growth</button>
        <button class="cnm-pill" data-category="reflection" role="tab">✍️ Reflection</button>
        <button class="cnm-pill" data-category="warning" role="tab">⚠️ Warnings</button>
    </div>

    <!-- Events List -->
    <div class="cnm-journey-events" id="journeyEventsList" role="list" aria-live="polite">
        <!-- Skeleton loading state -->
        <div class="cnm-journey-skeleton" id="journeySkeletonLoader" aria-label="Loading journey events">
            <?php for ($i = 0; $i < 3; $i++): ?>
            <div class="cnm-journey-skeleton-item">
                <div class="cnm-journey-skeleton-icon"></div>
                <div class="cnm-journey-skeleton-text">
                    <div class="cnm-journey-skeleton-line cnm-journey-skeleton-line--wide"></div>
                    <div class="cnm-journey-skeleton-line cnm-journey-skeleton-line--short"></div>
                </div>
            </div>
            <?php endfor; ?>
        </div>

        <!-- Empty state (hidden by default) -->
        <div class="cnm-journey-empty cnm-u-hidden" id="journeyEmptyState" aria-hidden="true">
            <div class="cnm-journey-empty-icon">🗺️</div>
            <p class="cnm-journey-empty-title">Your Journey starts today</p>
            <p class="cnm-journey-empty-sub">Complete a study session or take a test to begin.</p>
            <div class="cnm-journey-empty-actions">
                <button class="cnm-btn cnm-btn--primary" onclick="cnmNavigateTo('refocus')" id="journeyStartSessionBtn">
                    Start Study Session
                </button>
                <button class="cnm-btn cnm-btn--secondary" onclick="cnmOpenJourneyPage()" id="journeyViewFullBtn">
                    View Full Journey
                </button>
            </div>
        </div>

        <!-- Error state (hidden by default) -->
        <div class="cnm-journey-error cnm-u-hidden" id="journeyErrorState" aria-hidden="true">
            <p class="cnm-text-body cnm-text-error cnm-u-text-center cnm-p-5">
                ⚠️ Could not load Journey. <button class="cnm-link" id="journeyRetryBtn" onclick="cnmLoadJourneyWidget()">Retry</button>
            </p>
        </div>

        <!-- Events container (hidden until loaded) -->
        <div id="journeyEventsContainer" aria-label="Journey events" class="cnm-u-hidden">
        </div>
    </div>

    <!-- Footer -->
    <div class="cnm-journey-footer cnm-u-hidden" id="journeyWidgetFooter">
        <button class="cnm-journey-view-all" onclick="cnmOpenJourneyPage()" id="journeyViewAllBtn">
            View Complete Journey →
        </button>
    </div>
</div>

<?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<script type="application/json" id="cnmJourneyWidgetCfgJson"><?php echo wp_json_encode([
    'nonce'   => (string) $journeyNonce,
    'apiBase' => (string) get_rest_url(null, 'cnm-dashboard/v1'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
