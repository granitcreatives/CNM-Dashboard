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
<div class="cnm-auth-stage">
    <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
        <div class="cnm-auth-lang-bar" style="position: fixed; top: 16px; right: 20px; z-index: 50;">
            <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
        </div>
    <?php endif; ?>
    <div class="cnm-auth-shell">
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

        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 440px; padding: 40px; border-radius: 16px;">
            <div style="text-align: center; margin-bottom: 28px;">
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 30px; margin-bottom: 8px;">Choose a New Password</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Use at least 8 characters to protect your student account</p>
            </div>

            <?php if (!empty($error)): ?>
                <div style="background: rgba(220, 53, 69, 0.12); border: 1px solid #F87171; color: #F87171; padding: 12px 14px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;" role="alert">
                    <?php echo esc_html((string) $error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div style="background: rgba(74, 222, 128, 0.12); border: 1px solid #4ADE80; color: #4ADE80; padding: 12px 14px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;" role="status">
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
                        <input type="password" name="password" id="reset-pwd" class="cnm-input" placeholder="Minimum 8 characters" minlength="8" required style="width: 100%;">
                        <div class="cnm-inline-error" id="error-reset-pwd" style="color: #F87171; font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <div>
                        <label class="cnm-label-small" for="reset-pwd-confirm" style="display: block; margin-bottom: 8px;">Confirm New Password</label>
                        <input type="password" name="password_confirm" id="reset-pwd-confirm" class="cnm-input" placeholder="Re-enter new password" minlength="8" required style="width: 100%;">
                        <div class="cnm-inline-error" id="error-reset-confirm" style="color: #F87171; font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; min-height: 46px; font-size: 15px; margin-top: 6px;">Update Password</button>
                </form>
                <script>
                function validateResetPwdForm(form) {
                    var ok = true;
                    var e1 = document.getElementById('error-reset-pwd');
                    var e2 = document.getElementById('error-reset-confirm');
                    e1.style.display = 'none';
                    e2.style.display = 'none';
                    var p1 = form.password.value || '';
                    var p2 = form.password_confirm.value || '';
                    if (p1.length < 8) {
                        e1.textContent = 'New password must be at least 8 characters.';
                        e1.style.display = 'block';
                        ok = false;
                    }
                    if (p1 !== p2) {
                        e2.textContent = 'New passwords do not match.';
                        e2.style.display = 'block';
                        ok = false;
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
    </div>
</div>
<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n-dict.js', $cnmPluginFile) . '?ver=' . rawurlencode($cnmDictVer)); ?>" defer></script>
<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n.js', $cnmPluginFile) . '?ver=' . rawurlencode($cnmI18nVer)); ?>" defer></script>
