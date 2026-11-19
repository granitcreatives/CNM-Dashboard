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
    <span style="font-size: 16px;">💬</span>
    <span class="cnm-feedback-trigger-text">Beta Feedback</span>
</button>

<!-- Feedback Modal Overlay -->
<div class="cnm-modal-overlay" id="cnmFeedbackModal" style="display: none;" aria-hidden="true" role="dialog">
    <div class="cnm-modal-card">
        <!-- Modal Header -->
        <div class="cnm-modal-header">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 20px;">🚀</span>
                <span class="cnm-title-section">Closed Beta Feedback</span>
            </div>
            <button type="button" class="cnm-modal-close" id="cnmFeedbackClose" aria-label="Close modal">&times;</button>
        </div>

        <!-- Form Body -->
        <form id="cnmFeedbackForm" style="display: flex; flex-direction: column; gap: 14px; margin-top: 12px;">
            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">FEEDBACK TYPE</label>
                <select id="cnmFeedbackType" class="cnm-select" style="width: 100%;">
                    <option value="suggestion">💡 Feature Suggestion</option>
                    <option value="bug">🐛 Bug Report</option>
                    <option value="confusing">❓ Confusing Area</option>
                    <option value="missing_feature">✨ Missing Feature</option>
                    <option value="general">💬 General Comment</option>
                </select>
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">YOUR COMMENTS / OBSERVATIONS</label>
                <textarea id="cnmFeedbackComment" class="cnm-input" style="height: 110px; resize: vertical;" placeholder="Tell us how we can make your study dashboard better..." required></textarea>
            </div>

            <!-- Auto-captured Context Notice -->
            <div style="font-size: 11px; color: var(--text-muted); background: var(--sidebar-bg); padding: 8px 12px; border-radius: 6px; border: 1px solid var(--border-color);">
                🔒 Auto-capturing page context: <strong id="cnmFeedbackPageContext">Dashboard Overview</strong> (v2.0.0 Beta)
            </div>

            <!-- Submit Buttons -->
            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px;">
                <button type="button" class="cnm-btn cnm-btn--secondary" id="cnmFeedbackCancel">Cancel</button>
                <button type="submit" class="cnm-btn cnm-btn--primary" id="cnmFeedbackSubmit">Submit Feedback</button>
            </div>
        </form>

        <!-- Success Message -->
        <div id="cnmFeedbackSuccess" style="display: none; text-align: center; padding: 30px 10px;">
            <div style="font-size: 36px; margin-bottom: 8px;">🎉</div>
            <h4 style="color: var(--text-primary); margin: 0 0 6px 0;">Thank You!</h4>
            <p style="color: var(--text-secondary); font-size: 13px; margin: 0 0 16px 0;">Your feedback was logged successfully and sent directly to our product engineering team.</p>
            <button type="button" class="cnm-btn cnm-btn--primary" id="cnmFeedbackDone">Close</button>
        </div>
    </div>
</div>

<style>
/* Floating Feedback Button */
.cnm-feedback-trigger-btn {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--primary-gold, #F59E0B);
    color: var(--primary-gold, #F59E0B);
    border-radius: 30px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
    backdrop-filter: blur(10px);
    transition: transform 0.2s, background 0.2s;
    font-family: inherit;
    outline: none;
}
.cnm-feedback-trigger-btn:hover {
    transform: translateY(-2px);
    background: var(--primary-gold);
    color: #000;
}

/* Mobile & Overlay Suppression to prevent covering tasks, buttons or dialogs */
@media (max-width: 768px) {
    .cnm-feedback-trigger-btn {
        bottom: calc(76px + env(safe-area-inset-bottom, 0px)) !important;
        right: 12px !important;
        width: 44px !important;
        height: 44px !important;
        min-width: 44px !important;
        min-height: 44px !important;
        padding: 0 !important;
        justify-content: center;
        border-radius: 50%;
        opacity: 0.92;
    }
    .cnm-feedback-trigger-btn .cnm-feedback-trigger-text {
        display: none;
    }
}

body.menu-open .cnm-feedback-trigger-btn,
dialog[open] ~ .cnm-feedback-trigger-btn,
body:has(dialog[open]) .cnm-feedback-trigger-btn,
body:has(#cnmDreamTargetModal:not([hidden])) .cnm-feedback-trigger-btn,
body:has(.cnm-modal-overlay[style*="display: flex"]) .cnm-feedback-trigger-btn,
body:has(#cnmFeedbackModal[style*="display: flex"]) .cnm-feedback-trigger-btn {
    display: none !important;
}

/* Modal Styling */
.cnm-modal-overlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, 0.75);
    backdrop-filter: blur(8px);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.cnm-modal-card {
    background: var(--bg-primary, #0f0f0f);
    border: 1px solid var(--border-color, rgba(255,255,255,0.12));
    border-radius: 14px;
    padding: 24px;
    width: 100%;
    max-width: 480px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.6);
}
.cnm-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.cnm-modal-close {
    background: none;
    border: none;
    color: var(--text-muted);
    font-size: 24px;
    cursor: pointer;
    line-height: 1;
}
.cnm-modal-close:hover { color: var(--text-primary); }
</style>

<script>
(function() {
    'use strict';
    var nonce   = <?php echo wp_json_encode($feedbackNonce); ?>;
    var apiBase = <?php echo wp_json_encode(get_rest_url(null, 'cnm-dashboard/v2')); ?>;

    function el(id) { return document.getElementById(id); }

    function openModal() {
        var modal = el('cnmFeedbackModal');
        if (!modal) return;
        modal.style.display = 'flex';
        modal.removeAttribute('aria-hidden');

        var pageCtx = el('cnmFeedbackPageContext');
        if (pageCtx) {
            pageCtx.textContent = window.location.hash ? window.location.hash.substring(1) : 'Dashboard Overview';
        }

        // Log card_visit telemetry event
        fetch(apiBase + '/telemetry', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ event_type: 'feedback_modal_open', data: { hash: window.location.hash } })
        }).catch(function() {});
    }

    function closeModal() {
        var modal = el('cnmFeedbackModal');
        if (!modal) return;
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        el('cnmFeedbackForm').style.display = 'flex';
        el('cnmFeedbackSuccess').style.display = 'none';
    }

    document.addEventListener('DOMContentLoaded', function() {
        var trigger = el('cnmFeedbackTrigger');
        if (trigger) trigger.addEventListener('click', openModal);

        var closeBtn = el('cnmFeedbackClose');
        if (closeBtn) closeBtn.addEventListener('click', closeModal);

        var cancelBtn = el('cnmFeedbackCancel');
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        var doneBtn = el('cnmFeedbackDone');
        if (doneBtn) doneBtn.addEventListener('click', closeModal);

        var form = el('cnmFeedbackForm');
        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var submitBtn = el('cnmFeedbackSubmit');
                submitBtn.disabled = true;
                submitBtn.textContent = 'Submitting...';

                var type = el('cnmFeedbackType').value;
                var comment = el('cnmFeedbackComment').value;
                var context = window.location.hash ? window.location.hash.substring(1) : 'dashboard';

                fetch(apiBase + '/feedback', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify({
                        feedback_type: type,
                        comment: comment,
                        page_context: context
                    })
                })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Feedback';
                    if (res.success) {
                        el('cnmFeedbackForm').style.display = 'none';
                        el('cnmFeedbackSuccess').style.display = 'block';
                        el('cnmFeedbackComment').value = '';
                    }
                })
                .catch(function() {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Feedback';
                });
            });
        }
    });
})();
</script>
