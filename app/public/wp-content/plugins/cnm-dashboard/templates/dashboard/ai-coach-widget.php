<?php
/**
 * Component: AI Coach Widget
 * 
 * Renders the primary AI Coach Intelligence Engine card for the Student Dashboard homepage.
 * Provides daily focus recommendation, high-return chapter focus, and 3-step action priorities.
 */
$aiCoachNonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-card cnm-ai-coach-widget" id="aiCoachWidget">
    <!-- Card Header -->
    <div class="cnm-card-header">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span class="cnm-fs-2xl">🤖</span>
            <span class="cnm-title-section cnm-text-gold">AI Study Coach</span>
        </div>
        <span class="cnm-label-small cnm-bg-gold-soft cnm-text-gold cnm-u-font-bold">
            YOUR DAILY ADVICE
        </span>
    </div>

    <!-- Loading Shimmer -->
    <div class="cnm-ai-coach-skeleton" id="aiCoachSkeleton">
        <div class="cnm-ai-coach-skeleton-line cnm-w-3-4 cnm-h-icon-sm"></div>
        <div class="cnm-ai-coach-skeleton-line cnm-w-2-3 cnm-h-bar-lg cnm-u-mt-2"></div>
    </div>

    <!-- Content Body -->
    <div class="cnm-ai-coach-content" id="aiCoachContent" style="display: none;">
        <!-- Headline Quote -->
        <div class="cnm-ai-coach-headline" id="aiCoachHeadline">
            Getting your personalised advice for today...
        </div>

        <!-- Priorities Checklist -->
        <div class="cnm-ai-coach-section">
            <span class="cnm-ai-coach-subtitle">🎯 FOCUS ON THESE TODAY</span>
            <div class="cnm-ai-coach-priorities" id="aiCoachPriorities"></div>
        </div>

        <!-- Insights List -->
        <div class="cnm-ai-coach-section cnm-mt-3">
            <span class="cnm-ai-coach-subtitle">💡 STUDY INSIGHTS</span>
            <div class="cnm-ai-coach-insights" id="aiCoachInsights"></div>
        </div>
    </div>
</div>

<?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<script type="application/json" id="cnmAiCoachCfgJson"><?php echo wp_json_encode([
    'nonce'  => (string) $aiCoachNonce,
    'apiUrl' => (string) get_rest_url(null, 'cnm-dashboard/v2/ai-coach'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
