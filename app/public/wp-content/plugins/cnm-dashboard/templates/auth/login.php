<div style="display: flex; min-height: 100vh; align-items: center; justify-content: center; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.15), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.1), transparent); padding: 20px;">
    <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 420px; padding: 40px; border-radius: 16px;">
        <div style="text-align: center; margin-bottom: 32px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">CNM Student OS</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Enter credentials to access your dashboard</p>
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

        <form id="login-form" method="POST" action="<?php echo esc_url(home_url('/login')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateLoginForm(this);" novalidate>
            <?php wp_nonce_field('cnm_login_action', 'cnm_login_nonce'); ?>
            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                <input type="email" name="log" class="cnm-input" placeholder="Enter Email Address" required style="width: 100%;">
                <div class="cnm-inline-error" id="error-login-email" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label class="cnm-label-small">Password</label>
                    <a href="<?php echo esc_url(home_url('/forgot-password')); ?>" class="cnm-text-body" style="font-size: 12px; color: var(--primary-gold); text-decoration: none;">Forgot password?</a>
                </div>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="password" name="pwd" id="login-pwd" class="cnm-input" placeholder="••••••••" required style="width: 100%; padding-right: 40px;">
                    <button type="button" onclick="togglePasswordVisibility('login-pwd', this)" style="position: absolute; right: 12px; background: none; border: none; cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center; color: var(--text-secondary); width: 20px; height: 20px;">
                        <svg class="eye-icon-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: block;">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="eye-icon-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                            <line x1="1" y1="1" x2="23" y2="23"></line>
                        </svg>
                    </button>
                </div>
                <div class="cnm-inline-error" id="error-login-pwd" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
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
            } else {
                input.type = 'password';
                openIcon.style.display = 'block';
                closedIcon.style.display = 'none';
            }
        }
        function validateLoginForm(form) {
            let isValid = true;
            const errorEmail = document.getElementById('error-login-email');
            const errorPwd = document.getElementById('error-login-pwd');

            errorEmail.style.display = 'none';
            errorPwd.style.display = 'none';

            const emailInput = form.log.value.trim();
            const pwdInput = form.pwd.value;
            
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

            if (!pwdInput) {
                errorPwd.textContent = 'Password is required.';
                errorPwd.style.display = 'block';
                isValid = false;
            }

            return isValid;
        }
        </script>

        <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <p class="cnm-text-body" style="font-size: 14px;">Don't have an account? <a href="<?php echo esc_url(home_url('/register')); ?>" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Create an account</a></p>
        </div>
    </div>
</div>
