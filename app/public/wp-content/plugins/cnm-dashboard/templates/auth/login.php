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
        <div class="cnm-card cnm-glass-card cnm-auth-card" style="padding: 40px; border-radius: 16px;">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div style="text-align: center; margin-bottom: 28px;">
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">CNM Student Portal</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Sign in to your study workspace</p>
            </div>

            <?php if (!empty($resetSuccess)): ?>
                <div id="cnmResetSuccessBanner" style="background: rgba(74, 222, 128, 0.14); border: 1px solid #4ADE80; color: #4ADE80; padding: 12px 14px; border-radius: 8px; font-size: 14px; font-weight: 600; margin-bottom: 20px;" role="status" aria-live="polite">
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
