<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmDictVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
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
                <span class="cnm-auth-eyebrow">CNM Student Portal · 5-Program Study System</span>
                <h2 class="cnm-auth-arch-title">Build daily study momentum without burnout.</h2>
                <p class="cnm-auth-arch-sub">Create your student account to access focus blocks, concept drills, private study resets, and timed mock rehearsals.</p>
            </div>

            <div class="cnm-auth-programs">
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RECONNECT</span>
                    <div class="cnm-auth-program-desc">Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REINFORCE</span>
                    <div class="cnm-auth-program-desc">Turn weak concepts into reliable marks via spaced retrieval and speed-accuracy drills.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REFOCUS</span>
                    <div class="cnm-auth-program-desc">Run calm 25/50m focus blocks, daily missions, and weekly study reviews.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">REWIRE</span>
                    <div class="cnm-auth-program-desc">Private mindset reset studio and study habit tracker strictly for your eyes only.</div>
                </div>
                <div class="cnm-auth-program-row">
                    <span class="cnm-auth-program-badge">RISE</span>
                    <div class="cnm-auth-program-desc">Timed mock exam rehearsals, score trends, and exam-day pacing plans.</div>
                </div>
            </div>

            <div class="cnm-auth-arch-foot">
                <span>JEE &amp; NEET Ready</span>
                <span>·</span>
                <span>Recorded Study Progress</span>
                <span>·</span>
                <span>Private Reflections</span>
            </div>
        </section>

        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 520px; padding: 40px; border-radius: 16px;">
        <div style="text-align: center; margin-bottom: 24px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Create Student Account</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Join CNM Student Portal to organize and track your prep</p>
        </div>

        <?php if (!empty($error)): ?>
            <div style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>

        <form id="reg-form" method="POST" action="<?php echo esc_url(home_url('/register')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateRegisterForm(this);" novalidate>
            <?php wp_nonce_field('cnm_register_action', 'cnm_register_nonce'); ?>
            <input type="hidden" name="role" id="role-field" value="student">

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Full Name</label>
                <input type="text" name="name" class="cnm-input" placeholder="e.g. Rahul Sharma" required style="width: 100%;">
                <div class="cnm-inline-error" id="error-reg-name" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                <input type="email" name="email" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
                <div class="cnm-inline-error" id="error-reg-email" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Mobile Number</label>
                <input type="tel" name="mobile" class="cnm-input" placeholder="e.g. 9876543210" required style="width: 100%;" maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                <div class="cnm-inline-error" id="error-reg-mobile" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Password</label>
                <div class="cnm-auth-pwd-wrap">
                    <input type="password" name="password" id="reg-pwd" class="cnm-input cnm-auth-pwd-input" placeholder="Create secure password" required>
                    <button type="button" class="cnm-auth-pwd-toggle" onclick="togglePasswordVisibility('reg-pwd', this)" aria-label="Show or hide password" title="Show or hide password">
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
                <div class="cnm-reg-pwd-strength" id="cnmRegPwdStrength" aria-live="polite">
                    <div class="cnm-reg-pwd-bars" aria-hidden="true">
                        <span class="cnm-reg-pwd-seg" id="cnmPwdSeg1"></span>
                        <span class="cnm-reg-pwd-seg" id="cnmPwdSeg2"></span>
                        <span class="cnm-reg-pwd-seg" id="cnmPwdSeg3"></span>
                        <span class="cnm-reg-pwd-seg" id="cnmPwdSeg4"></span>
                    </div>
                    <span class="cnm-reg-pwd-label" id="cnmRegPwdStrengthLabel">Min 8 characters — mix uppercase, numbers &amp; symbols</span>
                </div>
                <div class="cnm-inline-error" id="error-reg-pwd" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
            </div>

            <!-- Student Metadata fields -->
            <div id="student-only-fields" style="display: flex; flex-direction: column; gap: 20px;">
                <div class="cnm-reg-two-col">
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Class prep</label>
                        <select name="class" class="cnm-input" style="width: 100%; background: #000; color: #fff;">
                            <option value="11">Class 11</option>
                            <option value="12" selected>Class 12</option>
                            <option value="Dropper">Dropper</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam</label>
                        <select name="target_exam" class="cnm-input" style="width: 100%; background: #000; color: #fff;">
                            <option value="JEE" selected>JEE</option>
                            <option value="NEET">NEET</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam Year</label>
                    <input type="number" name="target_year" class="cnm-input" value="<?php echo date('Y') + 1; ?>" style="width: 100%;">
                </div>
            </div>

            <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Create Account</button>
        </form>

        <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <p class="cnm-text-body" style="font-size: 14px;">Already have an account? <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Sign In</a></p>
        </div>
        </div>
    </div>
</div>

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
function validateRegisterForm(form) {
    let isValid = true;
    const errorName = document.getElementById('error-reg-name');
    const errorEmail = document.getElementById('error-reg-email');
    const errorMobile = document.getElementById('error-reg-mobile');
    const errorPwd = document.getElementById('error-reg-pwd');

    errorName.style.display = 'none';
    errorEmail.style.display = 'none';
    errorMobile.style.display = 'none';
    errorPwd.style.display = 'none';

    const name = form.name.value.trim();
    const email = form.email.value.trim();
    const mobile = form.mobile.value.trim().replace(/\s+/g, '');
    const password = form.password.value;

    const nameRegex = /^[a-zA-Z\s\-\'\.]+$/;
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const mobileRegex = /^[6-9][0-9]{9}$/;

    if (!name) {
        errorName.textContent = 'Full Name is required.';
        errorName.style.display = 'block';
        isValid = false;
    } else if (name.length < 2 || name.length > 100) {
        errorName.textContent = 'Full Name must be between 2 and 100 characters.';
        errorName.style.display = 'block';
        isValid = false;
    } else if (!nameRegex.test(name)) {
        errorName.textContent = 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.';
        errorName.style.display = 'block';
        isValid = false;
    }

    if (!email) {
        errorEmail.textContent = 'Email address is required.';
        errorEmail.style.display = 'block';
        isValid = false;
    } else if (!emailRegex.test(email)) {
        errorEmail.textContent = 'Please enter a valid email address.';
        errorEmail.style.display = 'block';
        isValid = false;
    }

    if (!mobile) {
        errorMobile.textContent = 'Mobile number is required.';
        errorMobile.style.display = 'block';
        isValid = false;
    } else if (!mobileRegex.test(mobile)) {
        errorMobile.textContent = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).';
        errorMobile.style.display = 'block';
        isValid = false;
    } else if (/^(.)\1{9}$/.test(mobile)) {
        errorMobile.textContent = 'obvious placeholder/test numbers are not allowed.';
        errorMobile.style.display = 'block';
        isValid = false;
    } else {
        const placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
        if (placeholders.includes(mobile)) {
            errorMobile.textContent = 'Obvious placeholder/test numbers are not allowed.';
            errorMobile.style.display = 'block';
            isValid = false;
        }
    }

    if (!password) {
        errorPwd.textContent = 'Password is required.';
        errorPwd.style.display = 'block';
        isValid = false;
    } else if (password.length < 8) {
        errorPwd.textContent = 'Password must be at least 8 characters long.';
        errorPwd.style.display = 'block';
        isValid = false;
    }

    return isValid;
}

(function() {
    const pwdInput = document.getElementById('reg-pwd');
    const labelEl = document.getElementById('cnmRegPwdStrengthLabel');
    const segs = [
        document.getElementById('cnmPwdSeg1'),
        document.getElementById('cnmPwdSeg2'),
        document.getElementById('cnmPwdSeg3'),
        document.getElementById('cnmPwdSeg4')
    ];
    if (!pwdInput || !labelEl) return;

    function updateStrength() {
        const val = pwdInput.value || '';
        let score = 0;
        if (val.length >= 8) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        const levels = [
            { cls: '', text: 'Min 8 characters — mix uppercase, numbers & symbols', color: '#94A3B8' },
            { cls: 'is-weak', text: 'Weak — reach 8+ characters with letters & numbers', color: '#F87171' },
            { cls: 'is-fair', text: 'Fair — add uppercase or a symbol to harden', color: '#F59E0B' },
            { cls: 'is-strong', text: 'Strong — good protection for your dashboard', color: '#38BDF8' },
            { cls: 'is-elite', text: 'Elite — strong passphrase locked', color: '#34D399' }
        ];
        const activeCount = val.length === 0 ? 0 : Math.max(1, score);
        const cfg = levels[activeCount];
        segs.forEach((seg, idx) => {
            if (!seg) return;
            seg.className = 'cnm-reg-pwd-seg' + (idx < activeCount && cfg.cls ? ' ' + cfg.cls : '');
        });
        labelEl.textContent = cfg.text;
        labelEl.style.color = cfg.color;
    }

    pwdInput.addEventListener('input', updateStrength);
})();
</script>

<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n-dict.js', $cnmPluginFile) . '?ver=' . rawurlencode($cnmDictVer)); ?>" defer></script>
<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n.js', $cnmPluginFile) . '?ver=' . rawurlencode($cnmI18nVer)); ?>" defer></script>
