<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmDictVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';

$googleConfigured = !empty($googleOAuthConfigured);
$googleStartUrl   = !empty($googleOAuthStartUrl) ? (string) $googleOAuthStartUrl : home_url('/auth/google/start');
$otpAuthNonce     = !empty($otpNonce) ? (string) $otpNonce : wp_create_nonce('cnm_otp_auth');
$otpSendEndpoint  = !empty($otpSendUrl) ? (string) $otpSendUrl : rest_url('cnm-dashboard/v1/auth/otp/send');
$otpVerifyEndpoint = !empty($otpVerifyUrl) ? (string) $otpVerifyUrl : rest_url('cnm-dashboard/v1/auth/otp/verify');
?>
<link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/refocus-zen.css', $cnmPluginFile) . '?ver=' . rawurlencode($cnmZenCssVer)); ?>">
<style>
.cnm-skip-link {
    position: absolute;
    top: -100px;
    left: 12px;
    z-index: 9999;
    padding: 10px 16px;
    border-radius: 8px;
    background: #F2B84B;
    color: #17120A;
    font-weight: 700;
    font-size: 14px;
    text-decoration: none;
}
.cnm-skip-link:focus {
    top: 12px;
    outline: 2px solid #FFFFFF;
    outline-offset: 2px;
}
.cnm-auth-card-topbar {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    margin-bottom: 14px;
}
/* Segmented Password | Mobile OTP Tab Switcher (Dark Default) */
.cnm-auth-mode-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
    padding: 4px;
    margin-bottom: 22px;
    border-radius: 12px;
    background: #0B1322;
    border: 1px solid #273952;
}
.cnm-auth-mode-tab {
    appearance: none;
    border: 0;
    border-radius: 9px;
    min-height: 44px;
    padding: 10px 14px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    background: transparent;
    color: #CBD5E1;
    transition: background-color 0.16s ease, color 0.16s ease;
}
.cnm-auth-mode-tab:hover {
    color: #F8FAFC;
    background: rgba(148, 163, 184, 0.12);
}
.cnm-auth-mode-tab:focus-visible {
    outline: 2px solid #F2B84B;
    outline-offset: 2px;
}
.cnm-auth-mode-tab[aria-selected="true"] {
    background: #F2B84B;
    color: #17120A;
    font-weight: 700;
}
.cnm-otp-status {
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 13.5px;
    line-height: 1.45;
    display: none;
}
.cnm-otp-status.is-info {
    display: block;
    background: #0F2A26;
    border: 1px solid #34D399;
    color: #A7F3D0;
}
.cnm-otp-status.is-error {
    display: block;
    background: #2C1219;
    border: 1px solid #F87171;
    color: #FCA5A5;
}
.cnm-otp-helper {
    margin: 6px 0 0;
    font-size: 12.5px;
    color: #CBD5E1;
    line-height: 1.4;
}
.cnm-otp-code-input {
    letter-spacing: 0.28em;
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    text-align: center;
    font-size: 18px;
}
.cnm-otp-actions-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.cnm-otp-code-step {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.cnm-otp-code-step[hidden] {
    display: none;
}
.cnm-otp-resend-btn {
    appearance: none;
    background: transparent;
    border: 1px solid #334A6B;
    color: #E2E8F0;
    border-radius: 8px;
    min-height: 44px;
    padding: 8px 14px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}
.cnm-otp-resend-btn:hover:not(:disabled) {
    background: rgba(148, 163, 184, 0.14);
}
.cnm-otp-resend-btn:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}
.cnm-auth-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 22px 0 16px;
    color: #CBD5E1;
    font-size: 12.5px;
    font-weight: 600;
}
.cnm-auth-divider::before,
.cnm-auth-divider::after {
    content: "";
    flex: 1;
    height: 1px;
    background: rgba(148, 163, 184, 0.26);
}
.cnm-google-auth-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    min-height: 46px;
    padding: 10px 16px;
    border-radius: 10px;
    background: #18253C;
    border: 1px solid #334A6B;
    color: #F8FAFC;
    font-size: 14.5px;
    font-weight: 600;
    text-decoration: none;
    box-sizing: border-box;
    transition: background-color 0.16s ease, border-color 0.16s ease;
}
.cnm-google-auth-btn:hover,
.cnm-google-auth-btn:focus-visible {
    background: #1F304D;
    border-color: #F2B84B;
    color: #FFFFFF;
}
.cnm-google-soon-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    width: 100%;
    padding: 12px 14px;
    border-radius: 10px;
    background: #131F33;
    border: 1px dashed #334A6B;
    color: #E2E8F0;
    box-sizing: border-box;
    text-align: center;
}
.cnm-google-soon-title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #F1F5F9;
}
.cnm-google-soon-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 999px;
    background: #1E2D45;
    border: 1px solid #3B5278;
    color: #F2B84B;
    font-size: 12px;
    font-weight: 600;
}
/* Daylight Light Mode Overrides (Strict WCAG 2.1 AA >= 4.5:1) */
html[data-cnm-theme="light"] .cnm-auth-mode-tabs {
    background: #EEF2F7;
    border-color: #CBD5E1;
}
html[data-cnm-theme="light"] .cnm-auth-mode-tab {
    color: #1E293B;
}
html[data-cnm-theme="light"] .cnm-auth-mode-tab:hover {
    background: #E2E8F0;
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-auth-mode-tab[aria-selected="true"] {
    background: #F2B84B;
    color: #17120A;
}
html[data-cnm-theme="light"] .cnm-otp-status.is-info {
    background: #ECFDF5;
    border-color: #059669;
    color: #065F46;
}
html[data-cnm-theme="light"] .cnm-otp-status.is-error {
    background: #FEF2F2;
    border-color: #DC2626;
    color: #991B1B;
}
html[data-cnm-theme="light"] .cnm-otp-helper {
    color: #334155;
}
html[data-cnm-theme="light"] .cnm-otp-resend-btn {
    background: #FFFFFF;
    border-color: #94A3B8;
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-otp-resend-btn:hover:not(:disabled) {
    background: #F1F5F9;
}
html[data-cnm-theme="light"] .cnm-auth-divider {
    color: #475569;
}
html[data-cnm-theme="light"] .cnm-auth-divider::before,
html[data-cnm-theme="light"] .cnm-auth-divider::after {
    background: #CBD5E1;
}
html[data-cnm-theme="light"] .cnm-google-auth-btn {
    background: #FFFFFF;
    border-color: #94A3B8;
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-google-auth-btn:hover,
html[data-cnm-theme="light"] .cnm-google-auth-btn:focus-visible {
    background: #F8FAFC;
    border-color: #8A5200;
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-google-soon-box {
    background: #F8FAFC;
    border-color: #CBD5E1;
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-google-soon-title {
    color: #0F172A;
}
html[data-cnm-theme="light"] .cnm-google-soon-badge {
    background: #FEF3C7;
    border-color: #D97706;
    color: #78350F;
}
html[data-cnm-theme="light"] #cnmResetSuccessBanner {
    background: #ECFDF5 !important;
    border-color: #059669 !important;
    color: #065F46 !important;
}
@media (min-width: 961px) {
    .cnm-auth-shell > .cnm-auth-arch-panel {
        grid-column: 1;
        grid-row: 1;
    }
    .cnm-auth-shell > .cnm-auth-card {
        grid-column: 2;
        grid-row: 1;
    }
}
</style>
<a href="#main-content" class="cnm-skip-link">Skip to main content</a>
<main id="main-content" class="cnm-auth-stage" tabindex="-1">
    <div class="cnm-auth-shell">
        <div class="cnm-card cnm-glass-card cnm-auth-card" style="padding: 40px; border-radius: 16px;">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div style="text-align: center; margin-bottom: 24px;">
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">CNM Student Portal</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Sign in to your study workspace</p>
            </div>

            <?php if (!empty($resetSuccess)): ?>
                <div id="cnmResetSuccessBanner" style="background: rgba(74, 222, 128, 0.14); border: 1px solid #4ADE80; color: #86EFAC; padding: 12px 14px; border-radius: 8px; font-size: 14px; font-weight: 600; margin-bottom: 20px;" role="status" aria-live="polite">
                    Password updated. Sign in with your new password.
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                    <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div role="status" aria-live="polite" style="background: rgba(40, 167, 69, 0.1); border: 1px solid var(--primary-emerald); color: var(--primary-emerald); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                    <?php echo esc_html($success); ?>
                </div>
            <?php endif; ?>

            <!-- Accessible Segmented Tab Switcher: Password | Mobile OTP -->
            <div class="cnm-auth-mode-tabs" role="tablist" aria-label="Choose sign-in method">
                <button
                    type="button"
                    id="tab-auth-password"
                    class="cnm-auth-mode-tab"
                    role="tab"
                    aria-selected="true"
                    aria-controls="panel-auth-password"
                    tabindex="0"
                >Password</button>
                <button
                    type="button"
                    id="tab-auth-otp"
                    class="cnm-auth-mode-tab"
                    role="tab"
                    aria-selected="false"
                    aria-controls="panel-auth-otp"
                    tabindex="-1"
                >Mobile OTP</button>
            </div>

            <!-- Panel 1: Email & Password Sign-In -->
            <div id="panel-auth-password" role="tabpanel" aria-labelledby="tab-auth-password">
                <form id="login-form" method="POST" action="<?php echo esc_url(home_url('/login')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateLoginForm(this);" novalidate>
                    <?php wp_nonce_field('cnm_login_action', 'cnm_login_nonce'); ?>
                    <?php if (!empty($redirectTo)): ?>
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr((string) $redirectTo); ?>">
                    <?php endif; ?>
                    <div>
                        <label for="login-email" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                        <input type="email" name="log" id="login-email" autocomplete="email" class="cnm-input" placeholder="Enter Email Address" required style="width: 100%;">
                        <div class="cnm-inline-error" id="error-login-email" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <label for="login-pwd" class="cnm-label-small">Password</label>
                            <a href="<?php echo esc_url(home_url('/forgot-password')); ?>" class="cnm-text-body" style="font-size: 12px; color: var(--primary-gold); text-decoration: none;">Forgot password?</a>
                        </div>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="pwd" id="login-pwd" autocomplete="current-password" class="cnm-input cnm-auth-pwd-input" placeholder="••••••••" required>
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="togglePasswordVisibility('login-pwd', this)" aria-pressed="false" aria-label="Show password" title="Show or hide password">
                                <svg class="eye-icon-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: block;" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                        <div class="cnm-inline-error" id="error-login-pwd" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Sign In</button>
                </form>
            </div>

            <!-- Panel 2: Indian Mobile OTP Sign-In -->
            <div id="panel-auth-otp" role="tabpanel" aria-labelledby="tab-auth-otp" hidden>
                <form id="otp-login-form" style="display: flex; flex-direction: column; gap: 18px;" novalidate>
                    <div id="otp-status-banner" class="cnm-otp-status" role="status" aria-live="polite"></div>

                    <div>
                        <label for="otp-mobile" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Registered Mobile Number (India +91)</label>
                        <input
                            type="tel"
                            name="mobile"
                            id="otp-mobile"
                            autocomplete="tel"
                            inputmode="numeric"
                            class="cnm-input"
                            placeholder="10-digit mobile (e.g. 9876543210)"
                            maxlength="16"
                            required
                            style="width: 100%;"
                        >
                        <p class="cnm-otp-helper">Enter the 10-digit mobile number linked to your CNM account. Accepts +91 or 10 digits.</p>
                        <div class="cnm-inline-error" id="error-otp-mobile" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <div id="otp-send-step">
                        <button type="button" id="btn-send-otp" class="cnm-btn cnm-btn-primary" style="width: 100%; min-height: 46px; font-size: 15px;">Send 6-Digit OTP</button>
                    </div>

                    <div id="otp-code-step" class="cnm-otp-code-step" hidden>
                        <div>
                            <label for="otp-code" class="cnm-label-small" style="display: block; margin-bottom: 8px;">6-Digit Verification Code</label>
                            <input
                                type="text"
                                name="otp"
                                id="otp-code"
                                autocomplete="one-time-code"
                                inputmode="numeric"
                                pattern="[0-9]{6}"
                                maxlength="6"
                                class="cnm-input cnm-otp-code-input"
                                placeholder="••••••"
                                style="width: 100%;"
                            >
                            <div class="cnm-inline-error" id="error-otp-code" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>

                        <button type="submit" id="btn-verify-otp" class="cnm-btn cnm-btn-primary" style="width: 100%; min-height: 46px; font-size: 15px;">Verify &amp; Sign In</button>

                        <div class="cnm-otp-actions-row">
                            <button type="button" id="btn-resend-otp" class="cnm-otp-resend-btn" disabled>Resend OTP (60s)</button>
                            <button type="button" id="btn-change-mobile" class="cnm-otp-resend-btn">Change Number</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Google OAuth 2.0 Sign-In -->
            <div class="cnm-auth-divider" aria-hidden="true"><span>or</span></div>
            <?php if ($googleConfigured): ?>
                <a href="<?php echo esc_url($googleStartUrl); ?>" id="cnmGoogleSignInBtn" class="cnm-google-auth-btn">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                        <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
                        <path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/>
                        <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                    </svg>
                    <span>Continue with Google</span>
                </a>
            <?php else: ?>
                <div id="cnmGoogleComingSoon" class="cnm-google-soon-box" role="note" aria-label="Google Sign-In status">
                    <span class="cnm-google-soon-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                            <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
                            <path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/>
                            <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                        </svg>
                        <span>Continue with Google</span>
                    </span>
                    <span class="cnm-google-soon-badge">Google Sign-In coming soon in production</span>
                </div>
            <?php endif; ?>

            <script>
            function togglePasswordVisibility(fieldId, button) {
                const input = document.getElementById(fieldId);
                const openIcon = button.querySelector('.eye-icon-open');
                const closedIcon = button.querySelector('.eye-icon-closed');
                if (input.type === 'password') {
                    input.type = 'text';
                    openIcon.style.display = 'none';
                    closedIcon.style.display = 'block';
                    button.setAttribute('aria-pressed', 'true');
                    button.setAttribute('aria-label', 'Hide password');
                } else {
                    input.type = 'password';
                    openIcon.style.display = 'block';
                    closedIcon.style.display = 'none';
                    button.setAttribute('aria-pressed', 'false');
                    button.setAttribute('aria-label', 'Show password');
                }
            }

            function validateLoginForm(form) {
                let isValid = true;
                let firstInvalid = null;
                const emailField = form.log;
                const pwdField = form.pwd;
                const errorEmail = document.getElementById('error-login-email');
                const errorPwd = document.getElementById('error-login-pwd');

                errorEmail.style.display = 'none';
                errorEmail.textContent = '';
                errorPwd.style.display = 'none';
                errorPwd.textContent = '';
                emailField.removeAttribute('aria-invalid');
                emailField.removeAttribute('aria-describedby');
                pwdField.removeAttribute('aria-invalid');
                pwdField.removeAttribute('aria-describedby');

                const emailInput = emailField.value.trim();
                const pwdInput = pwdField.value;
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

                if (!emailInput) {
                    errorEmail.textContent = 'Email address is required.';
                    errorEmail.style.display = 'block';
                    emailField.setAttribute('aria-invalid', 'true');
                    emailField.setAttribute('aria-describedby', 'error-login-email');
                    if (!firstInvalid) firstInvalid = emailField;
                    isValid = false;
                } else if (!emailRegex.test(emailInput)) {
                    errorEmail.textContent = 'Please enter a valid email address.';
                    errorEmail.style.display = 'block';
                    emailField.setAttribute('aria-invalid', 'true');
                    emailField.setAttribute('aria-describedby', 'error-login-email');
                    if (!firstInvalid) firstInvalid = emailField;
                    isValid = false;
                }

                if (!pwdInput) {
                    errorPwd.textContent = 'Password is required.';
                    errorPwd.style.display = 'block';
                    pwdField.setAttribute('aria-invalid', 'true');
                    pwdField.setAttribute('aria-describedby', 'error-login-pwd');
                    if (!firstInvalid) firstInvalid = pwdField;
                    isValid = false;
                }

                if (!isValid && firstInvalid && typeof firstInvalid.focus === 'function') {
                    firstInvalid.focus();
                }

                return isValid;
            }

            (function() {
                'use strict';
                var tabPassword = document.getElementById('tab-auth-password');
                var tabOtp = document.getElementById('tab-auth-otp');
                var panelPassword = document.getElementById('panel-auth-password');
                var panelOtp = document.getElementById('panel-auth-otp');
                var otpForm = document.getElementById('otp-login-form');
                var otpMobileInput = document.getElementById('otp-mobile');
                var otpCodeInput = document.getElementById('otp-code');
                var errMobile = document.getElementById('error-otp-mobile');
                var errCode = document.getElementById('error-otp-code');
                var statusBanner = document.getElementById('otp-status-banner');
                var btnSend = document.getElementById('btn-send-otp');
                var btnVerify = document.getElementById('btn-verify-otp');
                var btnResend = document.getElementById('btn-resend-otp');
                var btnChange = document.getElementById('btn-change-mobile');
                var sendStep = document.getElementById('otp-send-step');
                var codeStep = document.getElementById('otp-code-step');

                var otpCfg = {
                    sendUrl: <?php echo wp_json_encode($otpSendEndpoint); ?>,
                    verifyUrl: <?php echo wp_json_encode($otpVerifyEndpoint); ?>,
                    nonce: <?php echo wp_json_encode($otpAuthNonce); ?>,
                    redirectTo: <?php echo wp_json_encode((string) ($redirectTo ?? '')); ?>
                };
                var cooldownTimer = null;

                function activateTab(mode, moveFocus) {
                    var isOtp = (mode === 'otp');
                    if (tabPassword && tabOtp && panelPassword && panelOtp) {
                        tabPassword.setAttribute('aria-selected', isOtp ? 'false' : 'true');
                        tabPassword.setAttribute('tabindex', isOtp ? '-1' : '0');
                        tabOtp.setAttribute('aria-selected', isOtp ? 'true' : 'false');
                        tabOtp.setAttribute('tabindex', isOtp ? '0' : '-1');
                        panelPassword.hidden = isOtp;
                        panelOtp.hidden = !isOtp;
                        if (moveFocus) {
                            (isOtp ? tabOtp : tabPassword).focus();
                        }
                    }
                }

                if (tabPassword && tabOtp) {
                    tabPassword.addEventListener('click', function() { activateTab('password', false); });
                    tabOtp.addEventListener('click', function() { activateTab('otp', false); });
                    [tabPassword, tabOtp].forEach(function(tabEl) {
                        tabEl.addEventListener('keydown', function(e) {
                            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                                e.preventDefault();
                                activateTab(tabEl === tabPassword ? 'otp' : 'password', true);
                            }
                        });
                    });
                }

                function setStatus(kind, msg) {
                    if (!statusBanner) return;
                    statusBanner.className = 'cnm-otp-status';
                    statusBanner.textContent = '';
                    if (!msg) return;
                    statusBanner.textContent = msg;
                    statusBanner.className = 'cnm-otp-status ' + (kind === 'error' ? 'is-error' : 'is-info');
                }

                function clearOtpFieldErrors() {
                    if (errMobile) { errMobile.style.display = 'none'; errMobile.textContent = ''; }
                    if (errCode) { errCode.style.display = 'none'; errCode.textContent = ''; }
                    if (otpMobileInput) { otpMobileInput.removeAttribute('aria-invalid'); otpMobileInput.removeAttribute('aria-describedby'); }
                    if (otpCodeInput) { otpCodeInput.removeAttribute('aria-invalid'); otpCodeInput.removeAttribute('aria-describedby'); }
                }

                function normalizeClientMobile(raw) {
                    var cleaned = String(raw || '').replace(/[\s\-().]+/g, '');
                    if (cleaned.indexOf('+91') === 0) cleaned = cleaned.slice(3);
                    else if (cleaned.indexOf('0091') === 0) cleaned = cleaned.slice(4);
                    else if (cleaned.length === 12 && cleaned.indexOf('91') === 0) cleaned = cleaned.slice(2);
                    else if (cleaned.length === 11 && cleaned.indexOf('0') === 0) cleaned = cleaned.slice(1);
                    return /^[6-9]\d{9}$/.test(cleaned) ? cleaned : '';
                }

                function startCooldown(seconds) {
                    if (cooldownTimer) {
                        window.clearInterval(cooldownTimer);
                        cooldownTimer = null;
                    }
                    var remaining = Math.max(1, parseInt(seconds, 10) || 60);
                    if (!btnResend) return;
                    btnResend.disabled = true;
                    btnResend.textContent = 'Resend OTP (' + remaining + 's)';
                    cooldownTimer = window.setInterval(function() {
                        remaining -= 1;
                        if (remaining <= 0) {
                            window.clearInterval(cooldownTimer);
                            cooldownTimer = null;
                            btnResend.disabled = false;
                            btnResend.textContent = 'Resend OTP';
                        } else {
                            btnResend.textContent = 'Resend OTP (' + remaining + 's)';
                        }
                    }, 1000);
                }

                function requestOtp() {
                    clearOtpFieldErrors();
                    setStatus('', '');
                    var normalized = normalizeClientMobile(otpMobileInput ? otpMobileInput.value : '');
                    if (!normalized) {
                        if (errMobile) {
                            errMobile.textContent = 'Please enter a valid 10-digit Indian mobile number starting with 6–9.';
                            errMobile.style.display = 'block';
                        }
                        if (otpMobileInput) {
                            otpMobileInput.setAttribute('aria-invalid', 'true');
                            otpMobileInput.setAttribute('aria-describedby', 'error-otp-mobile');
                            otpMobileInput.focus();
                        }
                        return;
                    }

                    if (btnSend) { btnSend.disabled = true; btnSend.textContent = 'Sending OTP...'; }
                    if (btnResend) { btnResend.disabled = true; }

                    window.fetch(otpCfg.sendUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CNM-OTP-Nonce': otpCfg.nonce,
                            'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : otpCfg.nonce
                        },
                        body: JSON.stringify({ mobile: normalized, nonce: otpCfg.nonce })
                    })
                    .then(function(res) {
                        return res.json().catch(function() { return {}; }).then(function(data) {
                            return { ok: res.ok, status: res.status, data: data };
                        });
                    })
                    .then(function(result) {
                        if (result.ok && result.data && result.data.ok) {
                            setStatus('info', result.data.message || 'If this mobile number is linked to an account, a 6-digit OTP has been sent.');
                            if (sendStep) sendStep.hidden = true;
                            if (codeStep) { codeStep.hidden = false; }
                            if (otpMobileInput) otpMobileInput.readOnly = true;
                            startCooldown(result.data.cooldown_seconds || 60);
                            if (otpCodeInput) otpCodeInput.focus();
                        } else {
                            var msg = (result.data && result.data.message) ? result.data.message : 'Unable to send OTP right now. Please try again.';
                            setStatus('error', msg);
                            if (result.data && result.data.retry_after) {
                                startCooldown(result.data.retry_after);
                            }
                        }
                    })
                    .catch(function() {
                        setStatus('error', 'Network error while requesting OTP. Check your connection and try again.');
                    })
                    .finally(function() {
                        if (btnSend) { btnSend.disabled = false; btnSend.textContent = 'Send 6-Digit OTP'; }
                    });
                }

                if (btnSend) {
                    btnSend.addEventListener('click', requestOtp);
                }
                if (btnResend) {
                    btnResend.addEventListener('click', requestOtp);
                }
                if (btnChange) {
                    btnChange.addEventListener('click', function() {
                        if (sendStep) sendStep.hidden = false;
                        if (codeStep) codeStep.hidden = true;
                        if (otpMobileInput) { otpMobileInput.readOnly = false; otpMobileInput.focus(); }
                        if (otpCodeInput) otpCodeInput.value = '';
                        setStatus('', '');
                        clearOtpFieldErrors();
                    });
                }
                if (otpForm) {
                    otpForm.addEventListener('submit', function(e) {
                        e.preventDefault();
                        if (codeStep && codeStep.hidden) {
                            requestOtp();
                            return;
                        }
                        clearOtpFieldErrors();
                        setStatus('', '');

                        var normalized = normalizeClientMobile(otpMobileInput ? otpMobileInput.value : '');
                        var otpVal = String(otpCodeInput ? otpCodeInput.value : '').replace(/\s+/g, '');
                        if (!normalized) {
                            if (errMobile) {
                                errMobile.textContent = 'Please enter a valid 10-digit Indian mobile number.';
                                errMobile.style.display = 'block';
                            }
                            return;
                        }
                        if (!/^\d{6}$/.test(otpVal)) {
                            if (errCode) {
                                errCode.textContent = 'Please enter the 6-digit numeric OTP.';
                                errCode.style.display = 'block';
                            }
                            if (otpCodeInput) {
                                otpCodeInput.setAttribute('aria-invalid', 'true');
                                otpCodeInput.setAttribute('aria-describedby', 'error-otp-code');
                                otpCodeInput.focus();
                            }
                            return;
                        }

                        if (btnVerify) { btnVerify.disabled = true; btnVerify.textContent = 'Verifying...'; }

                        window.fetch(otpCfg.verifyUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CNM-OTP-Nonce': otpCfg.nonce,
                                'X-WP-Nonce': (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : otpCfg.nonce
                            },
                            body: JSON.stringify({
                                mobile: normalized,
                                otp: otpVal,
                                redirect_to: otpCfg.redirectTo,
                                nonce: otpCfg.nonce
                            })
                        })
                        .then(function(res) {
                            return res.json().catch(function() { return {}; }).then(function(data) {
                                return { ok: res.ok, status: res.status, data: data };
                            });
                        })
                        .then(function(result) {
                            if (result.ok && result.data && result.data.ok) {
                                setStatus('info', 'Verified! Opening your study workspace...');
                                window.location.assign(result.data.redirect_url || '/dashboard');
                            } else {
                                var msg = (result.data && result.data.message) ? result.data.message : 'Invalid or expired OTP. Please try again.';
                                setStatus('error', msg);
                                if (otpCodeInput) otpCodeInput.focus();
                            }
                        })
                        .catch(function() {
                            setStatus('error', 'Network error while verifying OTP. Please check your connection and try again.');
                        })
                        .finally(function() {
                            if (btnVerify) { btnVerify.disabled = false; btnVerify.textContent = 'Verify & Sign In'; }
                        });
                    });
                }
            })();
            </script>

            <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
                <p class="cnm-text-body" style="font-size: 14px;">Don't have an account? <a href="<?php echo esc_url(home_url('/register')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Create an account</a></p>
            </div>
        </div>

        <section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="CNM 5-Program Study System">
            <div>
                <span class="cnm-auth-eyebrow">CNM Student Portal · 5-Program Study System</span>
                <h2 class="cnm-auth-arch-title">Focused JEE &amp; NEET prep without burnout.</h2>
                <p class="cnm-auth-arch-sub">One calm study workspace built for clear concepts, steady daily practice, private reflections, and timed exam readiness.</p>
            </div>

            <div class="cnm-auth-programs">
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RECONNECT</span>
                    <div class="cnm-auth-program-desc">Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REINFORCE</span>
                    <div class="cnm-auth-program-desc">Lock core concepts through spaced retrieval and high-yield PYQ checkpoints.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REFOCUS</span>
                    <div class="cnm-auth-program-desc">Run distraction-free focus sprints, daily missions, and calm weekly plans.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REWIRE</span>
                    <div class="cnm-auth-program-desc">Private self-reflection tools to manage exam stress, procrastination, and low-energy days.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RISE</span>
                    <div class="cnm-auth-program-desc">Practice timed mock tests, review mistakes, and build calm exam-day pacing.</div>
                </div>
            </div>

            <div class="cnm-auth-arch-foot">
                <span>Private Student Reflections</span>
                <span>·</span>
                <span>Recorded Mock Progress</span>
                <span>·</span>
                <span>Zero Distraction Feed</span>
            </div>
            <div style="margin-top: 14px;">
                <a href="<?php echo esc_url(home_url('/plans')); ?>" class="cnm-auth-trial-explore-link" style="display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none;">
                    Explore 7-Day Free Trial &amp; Pro Plans &rarr;
                </a>
            </div>
        </section>
    </div>
</main>
