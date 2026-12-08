<?php
/**
 * Student Dashboard View: Live Sessions & Webinars
 *
 * Implements approved shared visual system and design tokens for live sessions.
 */
if (!defined('ABSPATH')) exit;

$currentStudentId = get_current_user_id();
$restNonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-live-student-wrap">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'reconnect', 'is_readonly_banner' => true]); } } ?>
    <!-- Top Header -->
    <div class="title-row">
        <div>
            <div class="eyebrow">LIVE SESSIONS</div>
            <h1>Interactive Masterclasses</h1>
            <p>Cohort masterclasses, doubt workshops, and mentor check-ins with external conferencing.</p>
        </div>
        <div class="date">
            <span class="tag">🌍 Timezone: <strong id="studentLocalTz" class="cnm-text-gold">Detecting...</strong></span>
        </div>
    </div>

    <!-- Alert Box -->
    <div id="studentLiveAlert" class="feedback cnm-u-hidden cnm-u-mb-5"></div>

    <!-- Tabs Navigation -->
    <div class="tabs cnm-u-mb-6">
        <button type="button" id="tabUpcoming" class="active" onclick="switchTab('upcoming')">
            Upcoming Sessions
        </button>
        <button type="button" id="tabMyRegistrations" onclick="switchTab('my_registrations')">
            My Registered Sessions
        </button>
        <button type="button" id="tabRecordings" onclick="switchTab('recordings')">
            Recordings & Resources
        </button>
    </div>

    <!-- Sessions Container -->
    <div id="sessionsListContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
        <div class="card cnm-u-text-center cnm-p-10 cnm-text-muted cnm-fs-md">
            Loading live sessions...
        </div>
    </div>
</div>

<!-- Modal: Recording & Resources Viewer -->
<div id="studentResourceModal" class="cnm-u-hidden cnm-fixed cnm-inset-0 cnm-bg-backdrop cnm-z-modal cnm-u-items-center cnm-u-justify-center cnm-blur-sm cnm-p-4">
    <div class="card cnm-u-w-full cnm-max-w-md cnm-max-h-modal cnm-overflow-y-auto cnm-p-6">
        <div class="section-head cnm-u-mb-4 cnm-border-b cnm-pb-2">
            <h3 id="resModalTitle" class="cnm-u-m-0 cnm-fs-lg cnm-u-font-bold cnm-text-gold">Session Recording & Materials</h3>
            <button type="button" onclick="closeResourceModal()" class="btn text cnm-fs-xl cnm-px-2 cnm-leading-none">&times;</button>
        </div>
        <div id="resModalContent"></div>
        <div class="cnm-u-mt-5 cnm-u-text-right">
            <button type="button" onclick="closeResourceModal()" class="btn">Close</button>
        </div>
    </div>
</div>

<script type="application/json" id="cnmLiveSessionsCfgJson"><?php echo wp_json_encode([
    'restNonce' => (string) $restNonce,
    'studentId' => (int) $currentStudentId,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
