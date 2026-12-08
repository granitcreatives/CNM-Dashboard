<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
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
        <div class="cnm-card cnm-glass-card cnm-auth-card cnm-u-w-full cnm-u-xaf383d cnm-u-x73fc9c cnm-u-x96e646">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div class="cnm-u-text-center cnm-u-x3e43f6">
                <h1 class="cnm-title-page cnm-text-gradient cnm-u-x425b32 cnm-u-mb-2">Reset Your Password</h1>
                <p class="cnm-text-body cnm-u-x0f6b1e">Enter your email address to receive a password reset link</p>
            </div>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" class="cnm-u-xf77bdb cnm-u-xeaf0d2 cnm-u-x1f6293 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xdf6710 cnm-u-mb-5">
                    <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div role="status" aria-live="polite" class="cnm-u-xde9f2a cnm-u-xd17585 cnm-u-x08c79a cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xdf6710 cnm-u-mb-5">
                    <?php echo esc_html($success); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?php echo esc_url(home_url('/forgot-password')); ?>" onsubmit="return validateForgotPasswordForm(this);" novalidate class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
                <?php wp_nonce_field('cnm_forgot_password_action', 'cnm_forgot_password_nonce'); ?>
                <div>
                    <label for="forgot-email" class="cnm-label-small cnm-u-block cnm-u-mb-2">Email Address</label>
                    <input type="email" name="user_login" id="forgot-email" autocomplete="email" class="cnm-input cnm-u-w-full" placeholder="e.g. rahul@domain.com" required>
                    <div class="cnm-inline-error cnm-u-x1f6293 cnm-u-x7a4594 cnm-u-mt-1 cnm-u-hidden" id="error-forgot-email" role="alert" aria-live="assertive"></div>
                </div>

                <button type="submit" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-u-x74d961 cnm-u-xf11276 cnm-u-mt-2">Send Reset Link</button>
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

            <div class="cnm-u-text-center cnm-u-x59caaa cnm-u-x882a3e cnm-u-x8322aa">
                <p class="cnm-text-body cnm-u-xdf6710"><a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit cnm-u-x38ae72 cnm-u-xbc605c cnm-u-font-semi">Return to Sign In</a></p>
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
