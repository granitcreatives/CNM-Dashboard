<?php
/**
 * Component: Student In-Dashboard Feedback Trigger & Floating Modal
 * 
 * Enables Beta students to submit instant feedback, bug reports, and suggestions.
 * Auto-captures: Student ID, active page context, browser user agent, and timestamp.
 */
$feedbackNonce = wp_create_nonce('wp_rest');
?>
<!-- Floating Trigger Button -->
<button type="button" class="cnm-feedback-trigger-btn" id="cnmFeedbackTrigger" aria-label="Submit Beta Feedback">
    <span class="cnm-fs-lg">💬</span>
    <span class="cnm-feedback-trigger-text">Beta Feedback</span>
</button>

<!-- Feedback Modal Overlay -->
<div class="cnm-modal-overlay cnm-u-hidden" id="cnmFeedbackModal" aria-hidden="true" role="dialog">
    <div class="cnm-modal-card">
        <!-- Modal Header -->
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                <span class="cnm-fs-2xl">🚀</span>
                <span class="cnm-title-section">Closed Beta Feedback</span>
            </div>
            <button type="button" class="cnm-modal-close" id="cnmFeedbackClose" aria-label="Close modal">&times;</button>
        </div>

        <!-- Form Body -->
        <form id="cnmFeedbackForm" class="cnm-u-flex cnm-u-flex-col cnm-gap-3 cnm-u-mt-3">
            <div>
                <label class="cnm-label-small cnm-u-block cnm-mb-2">FEEDBACK TYPE</label>
                <select id="cnmFeedbackType" class="cnm-select cnm-u-w-full">
                    <option value="suggestion">💡 Feature Suggestion</option>
                    <option value="bug">🐛 Bug Report</option>
                    <option value="confusing">❓ Confusing Area</option>
                    <option value="missing_feature">✨ Missing Feature</option>
                    <option value="general">💬 General Comment</option>
                </select>
            </div>

            <div>
                <label class="cnm-label-small cnm-u-block cnm-mb-2">YOUR COMMENTS / OBSERVATIONS</label>
                <textarea id="cnmFeedbackComment" class="cnm-input cnm-h-chart-sm cnm-resize-y" placeholder="Tell us how we can make your study dashboard better..." required></textarea>
            </div>

            <!-- Auto-captured Context Notice -->
            <div class="cnm-fs-xs cnm-text-muted cnm-bg-rail cnm-pad-btn-sm cnm-radius-sm cnm-border">
                🔒 Auto-capturing page context: <strong id="cnmFeedbackPageContext">Dashboard Overview</strong> (v2.0.0 Beta)
            </div>

            <!-- Submit Buttons -->
            <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-mt-2">
                <button type="button" class="cnm-btn cnm-btn--secondary" id="cnmFeedbackCancel">Cancel</button>
                <button type="submit" class="cnm-btn cnm-btn--primary" id="cnmFeedbackSubmit">Submit Feedback</button>
            </div>
        </form>

        <!-- Success Message -->
        <div id="cnmFeedbackSuccess" class="cnm-u-hidden cnm-u-text-center cnm-pad-card-lg">
            <div class="cnm-fs-hero cnm-u-mb-2">🎉</div>
            <h4 class="cnm-text-primary cnm-mb-2">Thank You!</h4>
            <p class="cnm-text-secondary cnm-fs-md cnm-mb-4">Your feedback was logged successfully and sent directly to our product engineering team.</p>
            <button type="button" class="cnm-btn cnm-btn--primary" id="cnmFeedbackDone">Close</button>
        </div>
    </div>
</div>

<?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<script type="application/json" id="cnmFeedbackCfgJson"><?php echo wp_json_encode([
    'nonce'   => (string) $feedbackNonce,
    'apiBase' => (string) get_rest_url(null, 'cnm-dashboard/v2'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
