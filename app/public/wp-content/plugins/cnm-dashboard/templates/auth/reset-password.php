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
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$isKeyValid    = !empty($keyValid);
?>
<?php
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
?>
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
        <div class="cnm-card cnm-glass-card cnm-auth-card cnm-u-w-full cnm-s-maxw-440px cnm-s-p-40px cnm-s-rad-16px">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div class="cnm-u-text-center cnm-u-mb-6">
                <h1 class="cnm-title-page cnm-text-gradient cnm-s-fs-30px cnm-u-mb-2">Choose a New Password</h1>
                <p class="cnm-text-body cnm-s-c-text-secondary">Use at least 8 characters to protect your student account</p>
            </div>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" class="cnm-s-bg-rgba-220-53-69-0p12 cnm-s-b-1px-solid-status-error cnm-u-text-error cnm-s-p-12px-14px cnm-s-rad-8px cnm-s-fs-14px cnm-u-mb-5">
                    <?php echo esc_html((string) $error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div role="status" aria-live="polite" class="cnm-s-bg-rgba-74-222-128-0p12 cnm-s-b-1px-solid-green cnm-s-c-green cnm-s-p-12px-14px cnm-s-rad-8px cnm-s-fs-14px cnm-u-mb-5">
                    <?php echo esc_html((string) $success); ?>
                </div>
            <?php endif; ?>

            <?php if ($isKeyValid): ?>
                <form id="reset-password-form" method="POST" action="<?php echo esc_url(home_url('/reset-password')); ?>" onsubmit="return validateResetPwdForm(this);" novalidate class="cnm-u-flex cnm-u-flex-col cnm-s-g-18px">
                    <?php wp_nonce_field('cnm_reset_password_action', 'cnm_reset_password_nonce'); ?>
                    <input type="hidden" name="key" value="<?php echo esc_attr((string) ($key ?? '')); ?>">
                    <input type="hidden" name="login" value="<?php echo esc_attr((string) ($login ?? '')); ?>">

                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-u-mb-2" for="reset-pwd">New Password</label>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="password" id="reset-pwd" autocomplete="new-password" class="cnm-input cnm-auth-pwd-input cnm-u-w-full" placeholder="Minimum 8 characters" minlength="8" required>
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="toggleResetPasswordVisibility('reset-pwd', this)" aria-pressed="false" aria-label="Show new password" title="Show or hide password">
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
                        <div class="cnm-inline-error cnm-u-text-error cnm-s-fs-12px cnm-u-mt-1 cnm-u-hidden" id="error-reset-pwd" role="alert" aria-live="assertive"></div>
                    </div>

                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-u-mb-2" for="reset-pwd-confirm">Confirm New Password</label>
                        <div class="cnm-auth-pwd-wrap">
                            <input type="password" name="password_confirm" id="reset-pwd-confirm" autocomplete="new-password" class="cnm-input cnm-auth-pwd-input cnm-u-w-full" placeholder="Re-enter new password" minlength="8" required>
                            <button type="button" class="cnm-auth-pwd-toggle" onclick="toggleResetPasswordVisibility('reset-pwd-confirm', this)" aria-pressed="false" aria-label="Show confirm password" title="Show or hide password">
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
                        <div class="cnm-inline-error cnm-u-text-error cnm-s-fs-12px cnm-u-mt-1 cnm-u-hidden" id="error-reset-confirm" role="alert" aria-live="assertive"></div>
                    </div>

                    <button type="submit" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-s-minh-46px cnm-s-fs-15px cnm-s-mt-6px">Update Password</button>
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
                <div class="cnm-u-text-center cnm-s-p-12px-0">
                    <p class="cnm-text-body cnm-s-c-text-secondary cnm-s-mb-18px">This password reset link is invalid or has expired. Request a new reset link below.</p>
                    <a href="<?php echo esc_url(home_url('/forgot-password')); ?>" class="cnm-btn cnm-btn-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44 cnm-s-p-10px-22px cnm-s-td-none">Request New Reset Link</a>
                </div>
            <?php endif; ?>

            <div class="cnm-u-text-center cnm-s-mt-28px cnm-s-bt-1px-solid-border-color cnm-s-pt-22px">
                <p class="cnm-text-body cnm-s-fs-14px"><a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit cnm-s-c-primary-gold cnm-s-td-none cnm-u-font-semi">Return to Sign In</a></p>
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
