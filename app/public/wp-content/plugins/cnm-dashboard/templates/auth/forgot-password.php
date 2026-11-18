<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
?>
<link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/refocus-zen.css', dirname(__DIR__, 2) . '/cnm-dashboard.php') . '?ver=' . rawurlencode($cnmZenCssVer)); ?>">
<div class="cnm-auth-stage">
    <div class="cnm-auth-shell">
        <section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="CNM 5-Program System Architecture">
            <div>
                <span class="cnm-auth-eyebrow">CNM Operating System · Secure Account Recovery</span>
                <h2 class="cnm-auth-arch-title">Resume your workspace without losing momentum.</h2>
                <p class="cnm-auth-arch-sub">Your rehearsal scores, daily mission records, spaced drill queue, and private REWIRE logs remain securely preserved while you reset access.</p>
            </div>

            <div class="cnm-auth-programs">
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RECONNECT</span>
                    <div class="cnm-auth-program-desc">Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REINFORCE</span>
                    <div class="cnm-auth-program-desc">Spaced revision queues and mistake-redemption cards stay synced.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REFOCUS</span>
                    <div class="cnm-auth-program-desc">Completed Pomodoro focus blocks and weekly blueprints remain logged.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REWIRE</span>
                    <div class="cnm-auth-program-desc">Personal cognitive resets &amp; private win notes remain strictly encrypted to you.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RISE</span>
                    <div class="cnm-auth-program-desc">Timed exam rehearsals and official mock trajectories stay ready to resume.</div>
                </div>
            </div>

            <div class="cnm-auth-arch-foot">
                <span>Zero Data Loss</span>
                <span>·</span>
                <span>Nonce-Protected Reset</span>
                <span>·</span>
                <span>Instant Re-Entry</span>
            </div>
        </section>

        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 420px; padding: 40px; border-radius: 16px;">
        <div style="text-align: center; margin-bottom: 32px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Recover Password</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Enter your email address to receive a password reset link</p>
        </div>

        <?php if (!empty($error)): ?>
            <div style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div style="background: rgba(40, 167, 69, 0.1); border: 1px solid var(--primary-emerald); color: var(--primary-emerald); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                <?php echo esc_html($success); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo esc_url(home_url('/forgot-password')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateForgotPasswordForm(this);" novalidate>
            <?php wp_nonce_field('cnm_forgot_password_action', 'cnm_forgot_password_nonce'); ?>
            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                <input type="email" name="user_login" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
                <div class="cnm-inline-error" id="error-forgot-email" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Send Reset Link</button>
        </form>

        <script>
        function validateForgotPasswordForm(form) {
            let isValid = true;
            const errorEmail = document.getElementById('error-forgot-email');
            errorEmail.style.display = 'none';

            const emailInput = form.user_login.value.trim();
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailInput) {
                errorEmail.textContent = 'Email address is required.';
                errorEmail.style.display = 'block';
                isValid = false;
            } else if (!emailRegex.test(emailInput)) {
                errorEmail.textContent = 'Please enter a valid email address.';
                errorEmail.style.display = 'block';
                isValid = false;
            }
            return isValid;
        }
        </script>

        <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <p class="cnm-text-body" style="font-size: 14px;"><a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Return to Sign In</a></p>
        </div>
        </div>
    </div>
</div>
