<?php
/**
 * Parent Mobile OTP Signup & Sign-In Screen (/parent/signup)
 */
if (!defined('ABSPATH')) {
    exit;
}

cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
cnm_enqueue_print_style('css/parent-portal.css', 'cnm-parent-portal');
cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome');
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
}

$otpCfg = [
    'nonce'     => (string) ($otpNonce ?? wp_create_nonce('cnm_otp_auth')),
    'sendUrl'   => (string) ($otpSendUrl ?? rest_url('cnm-dashboard/v1/parent/otp/send')),
    'verifyUrl' => (string) ($otpVerifyUrl ?? rest_url('cnm-dashboard/v1/parent/otp/verify')),
];
?>
<a href="#main-content" class="cnm-skip-link">Skip to main content</a>
<main id="main-content" class="cnm-parent-otp-stage" tabindex="-1">
    <section class="cnm-parent-otp-card" aria-labelledby="cnmParentOtpTitle">
        <span class="cnm-parent-digest-eyebrow">CNM PARENT PORTAL</span>
        <h1 id="cnmParentOtpTitle" class="cnm-parent-verdict-title">Parent Sign Up / OTP Sign In</h1>
        <p class="cnm-parent-section-sub">Create your Parent account or sign in instantly with your 10-digit Indian mobile number.</p>

        <div id="cnmParentOtpBanner" class="cnm-parent-modal-error" role="status" aria-live="polite"></div>

        <form id="cnmParentOtpForm" novalidate>
            <div class="cnm-parent-form-field">
                <label for="cnmParentOtpName" class="cnm-parent-form-label">Your Full Name (for new parent accounts)</label>
                <input type="text" id="cnmParentOtpName" name="full_name" class="cnm-parent-input" autocomplete="name" placeholder="e.g., Sunita Sharma">
            </div>
            <div class="cnm-parent-form-field">
                <label for="cnmParentOtpEmail" class="cnm-parent-form-label">Email Address (Optional, for weekly digests)</label>
                <input type="email" id="cnmParentOtpEmail" name="email" class="cnm-parent-input" autocomplete="email" placeholder="parent@example.com">
            </div>
            <div class="cnm-parent-form-field">
                <label for="cnmParentOtpMobile" class="cnm-parent-form-label">Mobile Number (India +91)</label>
                <input type="tel" id="cnmParentOtpMobile" name="mobile" class="cnm-parent-input" required autocomplete="tel" inputmode="numeric" maxlength="16" placeholder="10-digit mobile (e.g., 9876543210)">
            </div>

            <div id="cnmParentOtpSendWrap" class="cnm-u-mt-2">
                <button type="button" id="cnmBtnParentSendOtp" class="cnm-parent-action-btn is-gold cnm-u-w-full">Send 6-Digit OTP</button>
            </div>

            <div id="cnmParentOtpVerifyWrap" class="cnm-u-mt-3" hidden>
                <div class="cnm-parent-form-field">
                    <label for="cnmParentOtpCode" class="cnm-parent-form-label">6-Digit OTP Code</label>
                    <input type="text" id="cnmParentOtpCode" name="otp" class="cnm-parent-input" autocomplete="one-time-code" inputmode="numeric" maxlength="6" placeholder="••••••">
                </div>
                <button type="submit" id="cnmBtnParentVerifyOtp" class="cnm-parent-action-btn is-gold cnm-u-w-full">Verify OTP &amp; Continue</button>
            </div>
        </form>

        <div class="cnm-u-mt-4">
            <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-parent-gold-link">&larr; Back to Standard Sign In</a>
        </div>
    </section>
</main>

<script type="application/json" id="cnmParentOtpCfgJson"><?php echo wp_json_encode($otpCfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true);
cnm_enqueue_print_script('js/parent-otp-signup.js', 'cnm-parent-otp-js', [], true);
?>
