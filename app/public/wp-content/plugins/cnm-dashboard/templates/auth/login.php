<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';

$googleConfigured = !empty($googleOAuthConfigured);
$googleStartUrl   = !empty($googleOAuthStartUrl) ? (string) $googleOAuthStartUrl : home_url('/auth/google/start');
$otpAuthNonce     = !empty($otpNonce) ? (string) $otpNonce : wp_create_nonce('cnm_otp_auth');
$otpSendEndpoint  = !empty($otpSendUrl) ? (string) $otpSendUrl : rest_url('cnm-dashboard/v1/auth/otp/send');
$otpVerifyEndpoint = !empty($otpVerifyUrl) ? (string) $otpVerifyUrl : rest_url('cnm-dashboard/v1/auth/otp/verify');
?>
<?php
/**
 * Branded Student Login View (/login)
 *
 * Styles (including `html[data-cnm-theme="light"]` Daylight Light Mode overrides)
 * and OTP/form validation logic live in `assets/css/public-chrome.css` and `assets/js/public-chrome.js`.
 */
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome');
?>
<a href="#main-content" class="cnm-skip-link"><?php echo esc_html(cnm_t('Skip to main content', $cnmAuthLang)); ?></a>
<main id="main-content" class="cnm-auth-stage" tabindex="-1">
    <div class="cnm-auth-shell">
        <div class="cnm-card cnm-glass-card cnm-auth-card cnm-p-10 cnm-radius-lg">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div class="cnm-u-text-center cnm-u-mb-6">
                <h1 class="cnm-title-page cnm-text-gradient cnm-fs-4xl cnm-u-mb-2"><?php echo esc_html(cnm_t('CNM Student Portal', $cnmAuthLang)); ?></h1>
                <p class="cnm-text-body cnm-text-secondary"><?php echo esc_html(cnm_t('Sign in to your study workspace', $cnmAuthLang)); ?></p>
            </div>

            <?php if (!empty($resetSuccess)): ?>
                <div id="cnmResetSuccessBanner" role="status" aria-live="polite" class="cnm-bg-success-soft cnm-border-success cnm-u-color-emerald cnm-pad-card-sm cnm-radius-ctrl cnm-fs-base cnm-u-font-semi cnm-u-mb-5">
                    <?php echo esc_html(cnm_t('Password updated. Sign in with your new password.', $cnmAuthLang)); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" class="cnm-bg-error-soft cnm-border-error cnm-text-error cnm-p-3 cnm-radius-ctrl cnm-fs-base cnm-u-mb-5">
                    <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div role="status" aria-live="polite" class="cnm-bg-success-soft cnm-border-success cnm-text-success cnm-p-3 cnm-radius-ctrl cnm-fs-base cnm-u-mb-5">
                    <?php echo esc_html($success); ?>
                </div>
            <?php endif; ?>

            <!-- Accessible Segmented Tab Switcher: Password | Mobile OTP -->
            <div class="cnm-auth-mode-tabs" role="tablist" aria-label="<?php echo esc_attr(cnm_t('Choose sign-in method', $cnmAuthLang)); ?>">
                <button
                    type="button"
                    id="tab-auth-password"
                    class="cnm-auth-mode-tab"
                    role="tab"
                    aria-selected="true"
                    aria-controls="panel-auth-password"
                    tabindex="0"
                ><?php echo esc_html(cnm_t('Password', $cnmAuthLang)); ?></button>
                <button
                    type="button"
                    id="tab-auth-otp"
                    class="cnm-auth-mode-tab"
                    role="tab"
                    aria-selected="false"
                    aria-controls="panel-auth-otp"
                    tabindex="-1"
                ><?php echo esc_html(cnm_t('Mobile OTP', $cnmAuthLang)); ?></button>
            </div>

            <!-- Panel 1: Email & Password Sign-In -->
            <div id="panel-auth-password" role="tabpanel" aria-labelledby="tab-auth-password">
                <form id="login-form" method="POST" action="<?php echo esc_url(home_url('/login')); ?>" onsubmit="return validateLoginForm(this);" novalidate class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
                    <?php wp_nonce_field('cnm_login_action', 'cnm_login_nonce'); ?>
                    <?php if (!empty($redirectTo)): ?>
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr((string) $redirectTo); ?>">
                    <?php endif; ?>
                    <div>
                        <label for="login-email" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Email Address', $cnmAuthLang)); ?></label>
                        <input type="email" name="log" id="login-email" autocomplete="email" class="cnm-input cnm-u-w-full" placeholder="<?php echo esc_attr(cnm_t('Enter Email Address', $cnmAuthLang)); ?>" required>
                        <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-login-email" role="alert" aria-live="assertive"></div>
                    </div>

                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                            <label for="login-pwd" class="cnm-label-small"><?php echo esc_html(cnm_t('Password', $cnmAuthLang)); ?></label>
                            <a href="<?php echo esc_url(home_url('/forgot-password')); ?>" class="cnm-text-body cnm-fs-sm cnm-text-gold cnm-no-underline"><?php echo esc_html(cnm_t('Forgot password?', $cnmAuthLang)); ?></a>
                        </div>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="pwd" id="login-pwd" autocomplete="current-password" class="cnm-input cnm-auth-pwd-input" placeholder="••••••••" required>
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="togglePasswordVisibility('login-pwd', this)" aria-pressed="false" aria-label="<?php echo esc_attr(cnm_t('Show password', $cnmAuthLang)); ?>" title="<?php echo esc_attr(cnm_t('Show or hide password', $cnmAuthLang)); ?>">
                                <svg class="eye-icon-open cnm-u-block" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon-closed cnm-u-hidden" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                        <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-login-pwd" role="alert" aria-live="assertive"></div>
                    </div>

                    <button type="submit" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-h-avatar cnm-fs-body cnm-u-mt-2"><?php echo esc_html(cnm_t('Sign In', $cnmAuthLang)); ?></button>
                </form>
            </div>

            <!-- Panel 2: Indian Mobile OTP Sign-In -->
            <div id="panel-auth-otp" role="tabpanel" aria-labelledby="tab-auth-otp" hidden>
                <form id="otp-login-form" novalidate class="cnm-u-flex cnm-u-flex-col cnm-gap-4">
                    <div id="otp-status-banner" class="cnm-otp-status" role="status" aria-live="polite"></div>

                    <div>
                        <label for="otp-mobile" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Registered Mobile Number (India +91)', $cnmAuthLang)); ?></label>
                        <input
                            type="tel"
                            name="mobile"
                            id="otp-mobile"
                            autocomplete="tel"
                            inputmode="numeric"
                            class="cnm-input cnm-u-w-full"
                            placeholder="10-digit mobile (e.g. 9876543210)"
                            maxlength="16"
                            required
                        >
                        <p class="cnm-otp-helper"><?php echo esc_html(cnm_t('Enter the 10-digit mobile number linked to your CNM account. Accepts +91 or 10 digits.', $cnmAuthLang)); ?></p>
                        <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-otp-mobile" role="alert" aria-live="assertive"></div>
                    </div>

                    <div id="otp-send-step">
                        <button type="button" id="btn-send-otp" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-min-h-touch cnm-fs-body"><?php echo esc_html(cnm_t('Send 6-Digit OTP', $cnmAuthLang)); ?></button>
                    </div>

                    <div id="otp-code-step" class="cnm-otp-code-step" hidden>
                        <div>
                            <label for="otp-code" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('6-Digit Verification Code', $cnmAuthLang)); ?></label>
                            <input
                                type="text"
                                name="otp"
                                id="otp-code"
                                autocomplete="one-time-code"
                                inputmode="numeric"
                                pattern="[0-9]{6}"
                                maxlength="6"
                                class="cnm-input cnm-otp-code-input cnm-u-w-full"
                                placeholder="••••••"
                            >
                            <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-otp-code" role="alert" aria-live="assertive"></div>
                        </div>

                        <button type="submit" id="btn-verify-otp" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-min-h-touch cnm-fs-body"><?php echo esc_html(cnm_t('Verify & Sign In', $cnmAuthLang)); ?></button>

                        <div class="cnm-otp-actions-row">
                            <button type="button" id="btn-resend-otp" class="cnm-otp-resend-btn" disabled><?php echo esc_html(cnm_t('Resend OTP (60s)', $cnmAuthLang)); ?></button>
                            <button type="button" id="btn-change-mobile" class="cnm-otp-resend-btn"><?php echo esc_html(cnm_t('Change Number', $cnmAuthLang)); ?></button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Google OAuth 2.0 Sign-In -->
            <div class="cnm-auth-divider" aria-hidden="true"><span><?php echo esc_html(cnm_t('or', $cnmAuthLang)); ?></span></div>
            <?php if ($googleConfigured): ?>
                <a href="<?php echo esc_url($googleStartUrl); ?>" id="cnmGoogleSignInBtn" class="cnm-google-auth-btn">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                        <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
                        <path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/>
                        <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                    </svg>
                    <span><?php echo esc_html(cnm_t('Continue with Google', $cnmAuthLang)); ?></span>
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
                        <span><?php echo esc_html(cnm_t('Continue with Google', $cnmAuthLang)); ?></span>
                    </span>
                    <span class="cnm-google-soon-badge"><?php echo esc_html(cnm_t('Google Sign-In coming soon in production', $cnmAuthLang)); ?></span>
                </div>
            <?php endif; ?>

            <div class="cnm-u-text-center cnm-u-mt-4">
                <a href="<?php echo esc_url(home_url('/parent/signup')); ?>" class="cnm-text-body cnm-u-font-semi cnm-text-gold cnm-no-underline">
                    <?php echo esc_html(cnm_t('Are you a Parent? Sign up / Sign in with Mobile OTP', $cnmAuthLang)); ?> &rarr;
                </a>
            </div>

            <script type="application/json" id="cnmAuthOtpCfgJson"><?php echo wp_json_encode([
                'sendUrl'    => $otpSendEndpoint,
                'verifyUrl'  => $otpVerifyEndpoint,
                'nonce'      => $otpAuthNonce,
                'redirectTo' => (string) ($redirectTo ?? ''),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
            <?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>

            <div class="cnm-u-text-center cnm-mt-6 cnm-border-t cnm-pt-6">
                <p class="cnm-text-body cnm-fs-base"><?php echo esc_html(cnm_t("Don't have an account?", $cnmAuthLang)); ?> <a href="<?php echo esc_url(home_url('/register')); ?>" class="cnm-auth-link-hit cnm-text-gold cnm-no-underline cnm-u-font-semi"><?php echo esc_html(cnm_t('Create an account', $cnmAuthLang)); ?></a></p>
            </div>
        </div>

        <?php
        $panelMode = 'login';
        $isTrialIntent = false;
        include __DIR__ . '/partials/auth-architecture-panel.php';
        ?>
    </div>
</main>
