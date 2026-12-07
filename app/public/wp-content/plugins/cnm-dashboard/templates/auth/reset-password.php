<?php
/**
 * Branded Password Reset View (`/reset-password?key=...&login=...`)
 * Variables passed by AuthController::resetPassword(): $keyValid, $key, $login, $error, $success
 */
if (!defined('ABSPATH')) {
    exit;
}

$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmDictVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$isKeyValid    = !empty($keyValid);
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
        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 440px; padding: 40px; border-radius: 16px;">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div style="text-align: center; margin-bottom: 24px;">
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 30px; margin-bottom: 8px;">Choose a New Password</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Use at least 8 characters to protect your student account</p>
            </div>

            <?php if (!empty($error)): ?>
                <div style="background: rgba(220, 53, 69, 0.12); border: 1px solid #F87171; color: #F87171; padding: 12px 14px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;" role="alert" aria-live="assertive">
                    <?php echo esc_html((string) $error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div style="background: rgba(74, 222, 128, 0.12); border: 1px solid #4ADE80; color: #4ADE80; padding: 12px 14px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;" role="status" aria-live="polite">
                    <?php echo esc_html((string) $success); ?>
                </div>
            <?php endif; ?>

            <?php if ($isKeyValid): ?>
                <form id="reset-password-form" method="POST" action="<?php echo esc_url(home_url('/reset-password')); ?>" style="display: flex; flex-direction: column; gap: 18px;" onsubmit="return validateResetPwdForm(this);" novalidate>
                    <?php wp_nonce_field('cnm_reset_password_action', 'cnm_reset_password_nonce'); ?>
                    <input type="hidden" name="key" value="<?php echo esc_attr((string) ($key ?? '')); ?>">
                    <input type="hidden" name="login" value="<?php echo esc_attr((string) ($login ?? '')); ?>">

                    <div>
                        <label class="cnm-label-small" for="reset-pwd" style="display: block; margin-bottom: 8px;">New Password</label>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="password" id="reset-pwd" autocomplete="new-password" class="cnm-input cnm-auth-pwd-input" placeholder="Minimum 8 characters" minlength="8" required style="width: 100%;">
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="toggleResetPasswordVisibility('reset-pwd', this)" aria-pressed="false" aria-label="Show new password" title="Show or hide password">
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
                        <div class="cnm-inline-error" id="error-reset-pwd" role="alert" aria-live="assertive" style="color: #F87171; font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <div>
                        <label class="cnm-label-small" for="reset-pwd-confirm" style="display: block; margin-bottom: 8px;">Confirm New Password</label>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="password_confirm" id="reset-pwd-confirm" autocomplete="new-password" class="cnm-input cnm-auth-pwd-input" placeholder="Re-enter new password" minlength="8" required style="width: 100%;">
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="toggleResetPasswordVisibility('reset-pwd-confirm', this)" aria-pressed="false" aria-label="Show confirm password" title="Show or hide password">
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
                        <div class="cnm-inline-error" id="error-reset-confirm" role="alert" aria-live="assertive" style="color: #F87171; font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; min-height: 46px; font-size: 15px; margin-top: 6px;">Update Password</button>
                </form>
                <script>
                function toggleResetPasswordVisibility(fieldId, button) {
                    var input = document.getElementById(fieldId);
                    if (!input) return;
                    var openIcon = button.querySelector('.eye-icon-open');
                    var closedIcon = button.querySelector('.eye-icon-closed');
                    if (input.type === 'password') {
                        input.type = 'text';
                        if (openIcon) openIcon.style.display = 'none';
                        if (closedIcon) closedIcon.style.display = 'block';
                        button.setAttribute('aria-pressed', 'true');
                        button.setAttribute('aria-label', 'Hide password');
                    } else {
                        input.type = 'password';
                        if (openIcon) openIcon.style.display = 'block';
                        if (closedIcon) closedIcon.style.display = 'none';
                        button.setAttribute('aria-pressed', 'false');
                        button.setAttribute('aria-label', 'Show password');
                    }
                }
                function validateResetPwdForm(form) {
                    var ok = true;
                    var firstInvalid = null;
                    var f1 = form.password;
                    var f2 = form.password_confirm;
                    var e1 = document.getElementById('error-reset-pwd');
                    var e2 = document.getElementById('error-reset-confirm');
                    e1.style.display = 'none';
                    e1.textContent = '';
                    e2.style.display = 'none';
                    e2.textContent = '';
                    f1.removeAttribute('aria-invalid');
                    f1.removeAttribute('aria-describedby');
                    f2.removeAttribute('aria-invalid');
                    f2.removeAttribute('aria-describedby');
                    var p1 = f1.value || '';
                    var p2 = f2.value || '';
                    if (p1.length < 8) {
                        e1.textContent = 'New password must be at least 8 characters.';
                        e1.style.display = 'block';
                        f1.setAttribute('aria-invalid', 'true');
                        f1.setAttribute('aria-describedby', 'error-reset-pwd');
                        if (!firstInvalid) firstInvalid = f1;
                        ok = false;
                    }
                    if (p1 !== p2) {
                        e2.textContent = 'New passwords do not match.';
                        e2.style.display = 'block';
                        f2.setAttribute('aria-invalid', 'true');
                        f2.setAttribute('aria-describedby', 'error-reset-confirm');
                        if (!firstInvalid) firstInvalid = f2;
                        ok = false;
                    }
                    if (!ok && firstInvalid && typeof firstInvalid.focus === 'function') {
                        firstInvalid.focus();
                    }
                    return ok;
                }
                </script>
            <?php else: ?>
                <div style="text-align: center; padding: 12px 0;">
                    <p class="cnm-text-body" style="color: var(--text-secondary); margin-bottom: 18px;">This password reset link is invalid or has expired. Request a new reset link below.</p>
                    <a href="<?php echo esc_url(home_url('/forgot-password')); ?>" class="cnm-btn cnm-btn-primary" style="display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 22px; text-decoration: none;">Request New Reset Link</a>
                </div>
            <?php endif; ?>

            <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 22px;">
                <p class="cnm-text-body" style="font-size: 14px;"><a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Return to Sign In</a></p>
            </div>
        </div>

        <section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="CNM 5-Program Study System">
            <div>
                <span class="cnm-auth-eyebrow">CNM Student Portal · Secure Password Reset</span>
                <h2 class="cnm-auth-arch-title">Set a fresh password and get back to study.</h2>
                <p class="cnm-auth-arch-sub">All your enrolled 5R programs, recorded mock tests, revision queues, and private notes remain completely intact.</p>
            </div>
            <div class="cnm-auth-arch-foot">
                <span>Encrypted Password Update</span>
                <span>·</span>
                <span>Zero Data Loss</span>
            </div>
        </section>
    </div>
</main>
