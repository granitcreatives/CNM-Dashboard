<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmDictVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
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
        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 420px; padding: 40px; border-radius: 16px;">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div style="text-align: center; margin-bottom: 28px;">
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Reset Your Password</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Enter your email address to receive a password reset link</p>
            </div>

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

            <form method="POST" action="<?php echo esc_url(home_url('/forgot-password')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateForgotPasswordForm(this);" novalidate>
                <?php wp_nonce_field('cnm_forgot_password_action', 'cnm_forgot_password_nonce'); ?>
                <div>
                    <label for="forgot-email" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                    <input type="email" name="user_login" id="forgot-email" autocomplete="email" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
                    <div class="cnm-inline-error" id="error-forgot-email" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Send Reset Link</button>
            </form>

            <script>
            function validateForgotPasswordForm(form) {
                let isValid = true;
                const emailField = form.user_login;
                const errorEmail = document.getElementById('error-forgot-email');
                errorEmail.style.display = 'none';
                errorEmail.textContent = '';
                emailField.removeAttribute('aria-invalid');
                emailField.removeAttribute('aria-describedby');

                const emailInput = emailField.value.trim();
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

                if (!emailInput) {
                    errorEmail.textContent = 'Email address is required.';
                    errorEmail.style.display = 'block';
                    emailField.setAttribute('aria-invalid', 'true');
                    emailField.setAttribute('aria-describedby', 'error-forgot-email');
                    isValid = false;
                } else if (!emailRegex.test(emailInput)) {
                    errorEmail.textContent = 'Please enter a valid email address.';
                    errorEmail.style.display = 'block';
                    emailField.setAttribute('aria-invalid', 'true');
                    emailField.setAttribute('aria-describedby', 'error-forgot-email');
                    isValid = false;
                }
                if (!isValid && typeof emailField.focus === 'function') {
                    emailField.focus();
                }
                return isValid;
            }
            </script>

            <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
                <p class="cnm-text-body" style="font-size: 14px;"><a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Return to Sign In</a></p>
            </div>
        </div>

        <section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="CNM 5-Program Study System">
            <div>
                <span class="cnm-auth-eyebrow">CNM Student Portal · Account Recovery</span>
                <h2 class="cnm-auth-arch-title">Resume your study workspace without losing progress.</h2>
                <p class="cnm-auth-arch-sub">Your mock test scores, daily mission records, revision queue, and private REWIRE notes stay safely preserved while you reset your password.</p>
            </div>

            <div class="cnm-auth-programs">
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RECONNECT</span>
                    <div class="cnm-auth-program-desc">Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REINFORCE</span>
                    <div class="cnm-auth-program-desc">Spaced revision queues and mistake review cards stay synced.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REFOCUS</span>
                    <div class="cnm-auth-program-desc">Completed focus blocks and weekly study plans remain saved.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REWIRE</span>
                    <div class="cnm-auth-program-desc">Personal study resets and private reflections remain strictly private to you.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RISE</span>
                    <div class="cnm-auth-program-desc">Timed mock rehearsals and score trends stay ready to resume.</div>
                </div>
            </div>

            <div class="cnm-auth-arch-foot">
                <span>Zero Data Loss</span>
                <span>·</span>
                <span>Secure Password Reset</span>
                <span>·</span>
                <span>Instant Re-Entry</span>
            </div>
        </section>
    </div>
</main>
