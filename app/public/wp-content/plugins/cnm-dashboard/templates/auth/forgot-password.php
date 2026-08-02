<div style="display: flex; min-height: 100vh; align-items: center; justify-content: center; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.15), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.1), transparent); padding: 20px;">
    <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 420px; padding: 40px; border-radius: 16px;">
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
            <p class="cnm-text-body" style="font-size: 14px;"><a href="<?php echo esc_url(home_url('/login')); ?>" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Return to Sign In</a></p>
        </div>
    </div>
</div>
