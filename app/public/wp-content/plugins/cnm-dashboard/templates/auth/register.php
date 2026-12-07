<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmDictVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$cnmRegIntent  = isset($_POST['intent'])
    ? sanitize_key((string) $_POST['intent'])
    : (isset($_GET['intent']) ? sanitize_key((string) $_GET['intent']) : '');
$isTrialIntent = ($cnmRegIntent === 'trial');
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
.cnm-auth-trial-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 999px;
    background: rgba(74, 222, 128, 0.14);
    border: 1px solid rgba(74, 222, 128, 0.45);
    color: #4ADE80;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 12px;
}
html[data-cnm-theme="light"] .cnm-auth-trial-badge {
    background: #DCFCE7 !important;
    border-color: #15803D !important;
    color: #14532D !important;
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
        <div class="cnm-card cnm-glass-card cnm-auth-card" style="width: 100%; max-width: 520px; padding: 40px; border-radius: 16px;">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div style="text-align: center; margin-bottom: 24px;">
                <?php if ($isTrialIntent): ?>
                    <div id="cnmRegTrialBadge" class="cnm-auth-trial-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>7-Day Free Trial Ready After Setup &middot; &#8377;0 Today</span>
                    </div>
                <?php endif; ?>
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Create Student Account</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary);">Join CNM Student Portal to organize and track your prep</p>
            </div>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                    <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <form id="reg-form" method="POST" action="<?php echo esc_url(home_url('/register')); ?>" style="display: flex; flex-direction: column; gap: 20px;" onsubmit="return validateRegisterForm(this);" novalidate>
                <?php wp_nonce_field('cnm_register_action', 'cnm_register_nonce'); ?>
                <input type="hidden" name="role" id="role-field" value="student">
                <input type="hidden" name="intent" id="reg-intent" value="<?php echo esc_attr($cnmRegIntent); ?>">
                <input type="hidden" name="_cnm_legal_form_present" value="1">

                <div>
                    <label for="reg-name" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Full Name</label>
                    <input type="text" name="name" id="reg-name" autocomplete="name" class="cnm-input" placeholder="e.g. Rahul Sharma" required style="width: 100%;">
                    <div class="cnm-inline-error" id="error-reg-name" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <div>
                    <label for="reg-email" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                    <input type="email" name="email" id="reg-email" autocomplete="email" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
                    <div class="cnm-inline-error" id="error-reg-email" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <div>
                    <label for="reg-mobile" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Mobile Number</label>
                    <input type="tel" name="mobile" id="reg-mobile" autocomplete="tel" class="cnm-input" placeholder="e.g. 98201 45678" required style="width: 100%;" maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                    <div class="cnm-inline-error" id="error-reg-mobile" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <div>
                    <label for="reg-pwd" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Password</label>
                    <div class="cnm-auth-pwd-wrap">
                        <input type="password" name="password" id="reg-pwd" autocomplete="new-password" aria-describedby="cnmRegPwdStrength" class="cnm-input cnm-auth-pwd-input" placeholder="Create secure password" required>
                        <button type="button" class="cnm-auth-pwd-toggle" onclick="togglePasswordVisibility('reg-pwd', this)" aria-pressed="false" aria-label="Show password" title="Show or hide password">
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
                    <div class="cnm-reg-pwd-strength" id="cnmRegPwdStrength" aria-live="polite">
                        <div class="cnm-reg-pwd-bars" aria-hidden="true">
                            <span class="cnm-reg-pwd-seg" id="cnmPwdSeg1"></span>
                            <span class="cnm-reg-pwd-seg" id="cnmPwdSeg2"></span>
                            <span class="cnm-reg-pwd-seg" id="cnmPwdSeg3"></span>
                            <span class="cnm-reg-pwd-seg" id="cnmPwdSeg4"></span>
                        </div>
                        <span class="cnm-reg-pwd-label" id="cnmRegPwdStrengthLabel">Min 8 characters — mix uppercase, numbers &amp; symbols</span>
                    </div>
                    <div class="cnm-inline-error" id="error-reg-pwd" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <!-- Student Metadata fields -->
                <div id="student-only-fields" style="display: flex; flex-direction: column; gap: 20px;">
                    <div class="cnm-reg-two-col">
                        <div>
                            <label for="reg-class" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Class prep</label>
                            <select name="class" id="reg-class" class="cnm-input" style="width: 100%;">
                                <option value="11">Class 11</option>
                                <option value="12" selected>Class 12</option>
                                <option value="Dropper">Dropper</option>
                            </select>
                        </div>
                        <div>
                            <label for="reg-target-exam" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam</label>
                            <select name="target_exam" id="reg-target-exam" class="cnm-input" style="width: 100%;">
                                <option value="JEE" selected>JEE</option>
                                <option value="NEET">NEET</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="reg-target-year" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam Year</label>
                        <input type="number" name="target_year" id="reg-target-year" class="cnm-input" value="<?php echo (int) date('Y') + 1; ?>" style="width: 100%;">
                    </div>

                    <div>
                        <label for="reg-dob" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Date of Birth <span style="font-weight: 400; color: var(--text-secondary);">(India DPDP Act 2023 age check)</span></label>
                        <input type="date" name="dob" id="reg-dob" autocomplete="bday" class="cnm-input" max="<?php echo esc_attr(gmdate('Y-m-d')); ?>" style="width: 100%;">
                        <div class="cnm-inline-error" id="error-reg-dob" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>

                    <div id="cnm-guardian-fields" style="display: none; padding: 14px 16px; border-radius: 10px; border: 1px solid rgba(242, 184, 75, 0.45); background: rgba(242, 184, 75, 0.08); flex-direction: column; gap: 14px;">
                        <div style="font-size: 12.5px; line-height: 1.5; color: var(--text-primary);">
                            <strong style="color: var(--primary-gold);">Under-18 Parental Consent Notice (DPDP Act 2023):</strong>
                            Because you are under 18, we will email a 72-hour verifiable consent link to your Parent or Lawful Guardian.
                        </div>
                        <div>
                            <label for="reg-guardian-name" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Parent / Guardian Full Name</label>
                            <input type="text" name="guardian_name" id="reg-guardian-name" class="cnm-input" placeholder="e.g. Rajesh Sharma" style="width: 100%;">
                            <div class="cnm-inline-error" id="error-reg-guardian-name" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <div>
                            <label for="reg-guardian-email" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Parent / Guardian Email Address</label>
                            <input type="email" name="guardian_email" id="reg-guardian-email" class="cnm-input" placeholder="e.g. parent@domain.com" style="width: 100%;">
                            <div class="cnm-inline-error" id="error-reg-guardian-email" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="reg-accept-legal" style="display: flex; align-items: flex-start; gap: 10px; font-size: 13px; line-height: 1.5; color: var(--text-secondary); cursor: pointer;">
                        <input type="checkbox" name="accept_legal" id="reg-accept-legal" value="1" required style="margin-top: 3px; width: 18px; height: 18px; flex-shrink: 0;">
                        <span>
                            I agree to the
                            <a href="<?php echo esc_url(home_url('/terms')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--primary-gold); font-weight: 600;">Terms of Service</a>,
                            <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--primary-gold); font-weight: 600;">Privacy Policy (DPDP Act 2023)</a>, and
                            <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--primary-gold); font-weight: 600;">Refund Policy</a>.
                        </span>
                    </label>
                    <div class="cnm-inline-error" id="error-reg-legal" role="alert" aria-live="assertive" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                </div>

                <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Create Account</button>
            </form>

            <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
                <p class="cnm-text-body" style="font-size: 14px;">Already have an account? <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Sign In</a></p>
            </div>
        </div>

        <section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="CNM 5-Program Study System">
            <div>
                <?php if ($isTrialIntent): ?>
                    <div class="cnm-auth-trial-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>7-Day Free Trial Ready After Setup &middot; &#8377;0 Today</span>
                    </div>
                <?php endif; ?>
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
            <div style="margin-top: 14px;">
                <a href="<?php echo esc_url(home_url('/plans')); ?>" class="cnm-auth-trial-explore-link" style="display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none;">Explore 7-Day Free Trial &amp; Pro Plans &rarr;</a>
            </div>
        </section>
    </div>
</main>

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
function validateRegisterForm(form) {
    let isValid = true;
    let firstInvalid = null;
    const nameField = form.name;
    const emailField = form.email;
    const mobileField = form.mobile;
    const pwdField = form.password;

    const errorName = document.getElementById('error-reg-name');
    const errorEmail = document.getElementById('error-reg-email');
    const errorMobile = document.getElementById('error-reg-mobile');
    const errorPwd = document.getElementById('error-reg-pwd');

    errorName.style.display = 'none';
    errorName.textContent = '';
    errorEmail.style.display = 'none';
    errorEmail.textContent = '';
    errorMobile.style.display = 'none';
    errorMobile.textContent = '';
    errorPwd.style.display = 'none';
    errorPwd.textContent = '';

    nameField.removeAttribute('aria-invalid');
    nameField.removeAttribute('aria-describedby');
    emailField.removeAttribute('aria-invalid');
    emailField.removeAttribute('aria-describedby');
    mobileField.removeAttribute('aria-invalid');
    mobileField.removeAttribute('aria-describedby');
    pwdField.removeAttribute('aria-invalid');
    pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength');

    const name = nameField.value.trim();
    const email = emailField.value.trim();
    const mobile = mobileField.value.trim().replace(/\s+/g, '');
    const password = pwdField.value;

    const nameRegex = /^[a-zA-Z\s\-\'\.]+$/;
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const mobileRegex = /^[6-9][0-9]{9}$/;

    if (!name) {
        errorName.textContent = 'Full Name is required.';
        errorName.style.display = 'block';
        nameField.setAttribute('aria-invalid', 'true');
        nameField.setAttribute('aria-describedby', 'error-reg-name');
        if (!firstInvalid) firstInvalid = nameField;
        isValid = false;
    } else if (name.length < 2 || name.length > 100) {
        errorName.textContent = 'Full Name must be between 2 and 100 characters.';
        errorName.style.display = 'block';
        nameField.setAttribute('aria-invalid', 'true');
        nameField.setAttribute('aria-describedby', 'error-reg-name');
        if (!firstInvalid) firstInvalid = nameField;
        isValid = false;
    } else if (!nameRegex.test(name)) {
        errorName.textContent = 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.';
        errorName.style.display = 'block';
        nameField.setAttribute('aria-invalid', 'true');
        nameField.setAttribute('aria-describedby', 'error-reg-name');
        if (!firstInvalid) firstInvalid = nameField;
        isValid = false;
    }

    if (!email) {
        errorEmail.textContent = 'Email address is required.';
        errorEmail.style.display = 'block';
        emailField.setAttribute('aria-invalid', 'true');
        emailField.setAttribute('aria-describedby', 'error-reg-email');
        if (!firstInvalid) firstInvalid = emailField;
        isValid = false;
    } else if (!emailRegex.test(email)) {
        errorEmail.textContent = 'Please enter a valid email address.';
        errorEmail.style.display = 'block';
        emailField.setAttribute('aria-invalid', 'true');
        emailField.setAttribute('aria-describedby', 'error-reg-email');
        if (!firstInvalid) firstInvalid = emailField;
        isValid = false;
    }

    if (!mobile) {
        errorMobile.textContent = 'Mobile number is required.';
        errorMobile.style.display = 'block';
        mobileField.setAttribute('aria-invalid', 'true');
        mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
        if (!firstInvalid) firstInvalid = mobileField;
        isValid = false;
    } else if (!mobileRegex.test(mobile)) {
        errorMobile.textContent = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).';
        errorMobile.style.display = 'block';
        mobileField.setAttribute('aria-invalid', 'true');
        mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
        if (!firstInvalid) firstInvalid = mobileField;
        isValid = false;
    } else if (/^(.)\1{9}$/.test(mobile)) {
        errorMobile.textContent = 'Obvious placeholder/test numbers are not allowed.';
        errorMobile.style.display = 'block';
        mobileField.setAttribute('aria-invalid', 'true');
        mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
        if (!firstInvalid) firstInvalid = mobileField;
        isValid = false;
    } else {
        const placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
        if (placeholders.includes(mobile)) {
            errorMobile.textContent = 'Obvious placeholder/test numbers are not allowed.';
            errorMobile.style.display = 'block';
            mobileField.setAttribute('aria-invalid', 'true');
            mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
            if (!firstInvalid) firstInvalid = mobileField;
            isValid = false;
        }
    }

    if (!password) {
        errorPwd.textContent = 'Password is required.';
        errorPwd.style.display = 'block';
        pwdField.setAttribute('aria-invalid', 'true');
        pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength error-reg-pwd');
        if (!firstInvalid) firstInvalid = pwdField;
        isValid = false;
    } else if (password.length < 8) {
        errorPwd.textContent = 'Password must be at least 8 characters long.';
        errorPwd.style.display = 'block';
        pwdField.setAttribute('aria-invalid', 'true');
        pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength error-reg-pwd');
        if (!firstInvalid) firstInvalid = pwdField;
        isValid = false;
    }

    const dobField = document.getElementById('reg-dob');
    const errorDob = document.getElementById('error-reg-dob');
    const guardianNameField = document.getElementById('reg-guardian-name');
    const guardianEmailField = document.getElementById('reg-guardian-email');
    const errorGuardianName = document.getElementById('error-reg-guardian-name');
    const errorGuardianEmail = document.getElementById('error-reg-guardian-email');
    const legalCheckbox = document.getElementById('reg-accept-legal');
    const errorLegal = document.getElementById('error-reg-legal');

    if (errorDob) { errorDob.style.display = 'none'; errorDob.textContent = ''; }
    if (errorGuardianName) { errorGuardianName.style.display = 'none'; errorGuardianName.textContent = ''; }
    if (errorGuardianEmail) { errorGuardianEmail.style.display = 'none'; errorGuardianEmail.textContent = ''; }
    if (errorLegal) { errorLegal.style.display = 'none'; errorLegal.textContent = ''; }

    if (dobField && dobField.value) {
        const minorCheck = isMinorDob(dobField.value);
        if (minorCheck === null) {
            if (errorDob) { errorDob.textContent = 'Please enter a valid Date of Birth.'; errorDob.style.display = 'block'; }
            if (!firstInvalid) firstInvalid = dobField;
            isValid = false;
        } else if (minorCheck === true) {
            const gName = guardianNameField ? guardianNameField.value.trim() : '';
            const gEmail = guardianEmailField ? guardianEmailField.value.trim() : '';
            if (gName.length < 2) {
                if (errorGuardianName) { errorGuardianName.textContent = 'Parent/Guardian name is required for learners under 18.'; errorGuardianName.style.display = 'block'; }
                if (!firstInvalid && guardianNameField) firstInvalid = guardianNameField;
                isValid = false;
            }
            if (!emailRegex.test(gEmail)) {
                if (errorGuardianEmail) { errorGuardianEmail.textContent = 'Valid Parent/Guardian email is required for parental consent.'; errorGuardianEmail.style.display = 'block'; }
                if (!firstInvalid && guardianEmailField) firstInvalid = guardianEmailField;
                isValid = false;
            }
        }
    }

    if (legalCheckbox && !legalCheckbox.checked) {
        if (errorLegal) {
            errorLegal.textContent = 'Please accept the Terms of Service and Privacy Policy to continue.';
            errorLegal.style.display = 'block';
        }
        legalCheckbox.setAttribute('aria-invalid', 'true');
        if (!firstInvalid) firstInvalid = legalCheckbox;
        isValid = false;
    }

    if (!isValid && firstInvalid && typeof firstInvalid.focus === 'function') {
        firstInvalid.focus();
    }

    return isValid;
}

function isMinorDob(dobStr) {
    if (!dobStr || !/^\d{4}-\d{2}-\d{2}$/.test(dobStr)) return null;
    const parts = dobStr.split('-').map(Number);
    const dob = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    const now = new Date();
    if (isNaN(dob.getTime()) || dob > now) return null;
    let age = now.getUTCFullYear() - dob.getUTCFullYear();
    const mDiff = now.getUTCMonth() - dob.getUTCMonth();
    if (mDiff < 0 || (mDiff === 0 && now.getUTCDate() < dob.getUTCDate())) {
        age--;
    }
    return age < 18;
}

(function() {
    const dobEl = document.getElementById('reg-dob');
    const guardianWrap = document.getElementById('cnm-guardian-fields');
    if (dobEl && guardianWrap) {
        const syncMinorFields = function() {
            const minor = isMinorDob(dobEl.value);
            guardianWrap.style.display = minor === true ? 'flex' : 'none';
        };
        dobEl.addEventListener('change', syncMinorFields);
        dobEl.addEventListener('input', syncMinorFields);
    }
})();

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
