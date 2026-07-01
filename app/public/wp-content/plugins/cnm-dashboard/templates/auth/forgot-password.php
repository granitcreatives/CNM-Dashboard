<div style="display: flex; min-height: 100vh; align-items: center; justify-content: center; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.15), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.1), transparent); padding: 20px;">
    <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 420px; padding: 40px; border-radius: 16px;">
        <div style="text-align: center; margin-bottom: 32px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Recover Password</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Enter your email or username to receive a password reset link</p>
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

        <form method="POST" action="<?php echo esc_url(home_url('/forgot-password')); ?>" style="display: flex; flex-direction: column; gap: 20px;">
            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Username or Email Address</label>
                <input type="text" name="user_login" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
            </div>

            <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Send Reset Link</button>
        </form>

        <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <p class="cnm-text-body" style="font-size: 14px;"><a href="<?php echo esc_url(home_url('/login')); ?>" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Return to Sign In</a></p>
        </div>
    </div>
</div>
