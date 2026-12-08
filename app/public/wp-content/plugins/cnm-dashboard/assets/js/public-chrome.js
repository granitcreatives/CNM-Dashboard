/**
 * CNM Public Chrome, Auth, Commerce, Legal, Shell & Dashboard Widgets Bundle
 *
 * Extracted from inline <script> blocks across auth, commerce, legal, layout,
 * component, and dashboard templates. Config is passed via <script type="application/json">
 * data islands or data-* attributes (zero inline executable <script> tags, zero native dialogs).
 */
(function (root) {
    'use strict';

    function parseJsonEl(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (e) {
            return null;
        }
    }

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
        });
    }

    function escapeAttr(str) {
        return String(str == null ? '' : str).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    // =========================================================================
    // 1. Immediate Bootstrap Config Hydration (runs synchronously in <head> or <body>)
    // =========================================================================
    var shellBoot = parseJsonEl('cnmShellBootstrapConfigJson');
    if (shellBoot) {
        root.wpApiSettings = root.wpApiSettings || {};
        if (shellBoot.restRoot) root.wpApiSettings.root = shellBoot.restRoot;
        if (shellBoot.restNonce) root.wpApiSettings.nonce = shellBoot.restNonce;
        if (typeof shellBoot.studentId !== 'undefined') root.wpApiSettings.student_id = shellBoot.studentId;
        if (shellBoot.langConfig) {
            root.CNM_LANG_CONFIG = shellBoot.langConfig;
            root.CNM_I18N_CONFIG = root.CNM_LANG_CONFIG;
        }
        if (shellBoot.prefsPayload) root.CNM_STUDENT_PREFS = shellBoot.prefsPayload;
        if (shellBoot.shellPulse) root.CNM_SHELL_PULSE = shellBoot.shellPulse;
        if (shellBoot.pulseConfig && !root.CNM_PULSE_CONFIG) root.CNM_PULSE_CONFIG = shellBoot.pulseConfig;
        if (shellBoot.mathConfig) root.CNM_MATH_CONFIG = shellBoot.mathConfig;
    }

    var langOnlyBoot = parseJsonEl('cnmLangConfigJson');
    if (langOnlyBoot) {
        root.CNM_LANG_CONFIG = langOnlyBoot;
        root.CNM_I18N_CONFIG = root.CNM_LANG_CONFIG;
    }

    var parentCfgBoot = parseJsonEl('cnmParentConfigJson');
    if (parentCfgBoot) {
        root.CNM_PARENT_CONFIG = parentCfgBoot;
    }

    var parentOtpBoot = parseJsonEl('cnmParentOtpCfgJson');
    if (parentOtpBoot) {
        root.CNM_PARENT_OTP_CFG = parentOtpBoot;
    }

    // =========================================================================
    // 2. Global Auth & Onboarding Handlers (referenced by inline form/button attrs)
    // =========================================================================
    root.togglePasswordVisibility = function (fieldId, button) {
        var input = document.getElementById(fieldId);
        if (!input || !button) return;
        var openIcon = button.querySelector('.eye-icon-open');
        var closedIcon = button.querySelector('.eye-icon-closed');
        if (input.type === 'password') {
            input.type = 'text';
            if (openIcon) openIcon.style.display = 'none';
            if (closedIcon) closedIcon.style.display = 'block';
            button.setAttribute('aria-pressed', 'true');
            button.setAttribute('aria-label', 'Hide password');
        } else {
            input.type = 'password';
            if (openIcon) openIcon.style.display = 'block';
            if (closedIcon) closedIcon.style.display = 'none';
            button.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-label', 'Show password');
        }
    };

    root.toggleResetPasswordVisibility = root.togglePasswordVisibility;

    root.validateLoginForm = function (form) {
        var isValid = true;
        var firstInvalid = null;
        var emailField = form.log;
        var pwdField = form.pwd;
        var errorEmail = document.getElementById('error-login-email');
        var errorPwd = document.getElementById('error-login-pwd');

        if (errorEmail) { errorEmail.style.display = 'none'; errorEmail.textContent = ''; }
        if (errorPwd) { errorPwd.style.display = 'none'; errorPwd.textContent = ''; }
        emailField.removeAttribute('aria-invalid');
        emailField.removeAttribute('aria-describedby');
        pwdField.removeAttribute('aria-invalid');
        pwdField.removeAttribute('aria-describedby');

        var emailInput = emailField.value.trim();
        var pwdInput = pwdField.value;
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (!emailInput) {
            if (errorEmail) { errorEmail.textContent = 'Email address is required.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-login-email');
            if (!firstInvalid) firstInvalid = emailField;
            isValid = false;
        } else if (!emailRegex.test(emailInput)) {
            if (errorEmail) { errorEmail.textContent = 'Please enter a valid email address.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-login-email');
            if (!firstInvalid) firstInvalid = emailField;
            isValid = false;
        }

        if (!pwdInput) {
            if (errorPwd) { errorPwd.textContent = 'Password is required.'; errorPwd.style.display = 'block'; }
            pwdField.setAttribute('aria-invalid', 'true');
            pwdField.setAttribute('aria-describedby', 'error-login-pwd');
            if (!firstInvalid) firstInvalid = pwdField;
            isValid = false;
        }

        if (!isValid && firstInvalid && typeof firstInvalid.focus === 'function') {
            firstInvalid.focus();
        }
        return isValid;
    };

    root.validateForgotPasswordForm = function (form) {
        var isValid = true;
        var emailField = form.user_login;
        var errorEmail = document.getElementById('error-forgot-email');
        if (errorEmail) { errorEmail.style.display = 'none'; errorEmail.textContent = ''; }
        emailField.removeAttribute('aria-invalid');
        emailField.removeAttribute('aria-describedby');

        var emailInput = emailField.value.trim();
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (!emailInput) {
            if (errorEmail) { errorEmail.textContent = 'Email address is required.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-forgot-email');
            isValid = false;
        } else if (!emailRegex.test(emailInput)) {
            if (errorEmail) { errorEmail.textContent = 'Please enter a valid email address.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-forgot-email');
            isValid = false;
        }
        if (!isValid && typeof emailField.focus === 'function') {
            emailField.focus();
        }
        return isValid;
    };

    root.validateResetPwdForm = function (form) {
        var ok = true;
        var firstInvalid = null;
        var f1 = form.password;
        var f2 = form.password_confirm;
        var e1 = document.getElementById('error-reset-pwd');
        var e2 = document.getElementById('error-reset-confirm');
        if (e1) { e1.style.display = 'none'; e1.textContent = ''; }
        if (e2) { e2.style.display = 'none'; e2.textContent = ''; }
        f1.removeAttribute('aria-invalid');
        f1.removeAttribute('aria-describedby');
        f2.removeAttribute('aria-invalid');
        f2.removeAttribute('aria-describedby');
        var p1 = f1.value || '';
        var p2 = f2.value || '';
        if (p1.length < 8) {
            if (e1) { e1.textContent = 'New password must be at least 8 characters.'; e1.style.display = 'block'; }
            f1.setAttribute('aria-invalid', 'true');
            f1.setAttribute('aria-describedby', 'error-reset-pwd');
            if (!firstInvalid) firstInvalid = f1;
            ok = false;
        }
        if (p1 !== p2) {
            if (e2) { e2.textContent = 'New passwords do not match.'; e2.style.display = 'block'; }
            f2.setAttribute('aria-invalid', 'true');
            f2.setAttribute('aria-describedby', 'error-reset-confirm');
            if (!firstInvalid) firstInvalid = f2;
            ok = false;
        }
        if (!ok && firstInvalid && typeof firstInvalid.focus === 'function') {
            firstInvalid.focus();
        }
        return ok;
    };

    root.isMinorDob = function (dobStr) {
        if (!dobStr || !/^\d{4}-\d{2}-\d{2}$/.test(dobStr)) return null;
        var parts = dobStr.split('-').map(Number);
        var dob = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
        var now = new Date();
        if (isNaN(dob.getTime()) || dob > now) return null;
        var age = now.getUTCFullYear() - dob.getUTCFullYear();
        var mDiff = now.getUTCMonth() - dob.getUTCMonth();
        if (mDiff < 0 || (mDiff === 0 && now.getUTCDate() < dob.getUTCDate())) {
            age--;
        }
        return age < 18;
    };

    root.validateRegisterForm = function (form) {
        var isValid = true;
        var firstInvalid = null;
        var nameField = form.name;
        var emailField = form.email;
        var mobileField = form.mobile;
        var pwdField = form.password;

        var errorName = document.getElementById('error-reg-name');
        var errorEmail = document.getElementById('error-reg-email');
        var errorMobile = document.getElementById('error-reg-mobile');
        var errorPwd = document.getElementById('error-reg-pwd');

        if (errorName) { errorName.style.display = 'none'; errorName.textContent = ''; }
        if (errorEmail) { errorEmail.style.display = 'none'; errorEmail.textContent = ''; }
        if (errorMobile) { errorMobile.style.display = 'none'; errorMobile.textContent = ''; }
        if (errorPwd) { errorPwd.style.display = 'none'; errorPwd.textContent = ''; }

        nameField.removeAttribute('aria-invalid');
        nameField.removeAttribute('aria-describedby');
        emailField.removeAttribute('aria-invalid');
        emailField.removeAttribute('aria-describedby');
        mobileField.removeAttribute('aria-invalid');
        mobileField.removeAttribute('aria-describedby');
        pwdField.removeAttribute('aria-invalid');
        pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength');

        var name = nameField.value.trim();
        var email = emailField.value.trim();
        var mobile = mobileField.value.trim().replace(/\s+/g, '');
        var password = pwdField.value;

        var nameRegex = /^[a-zA-Z\s\-\'\.]+$/;
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        var mobileRegex = /^[6-9][0-9]{9}$/;

        if (!name) {
            if (errorName) { errorName.textContent = 'Full Name is required.'; errorName.style.display = 'block'; }
            nameField.setAttribute('aria-invalid', 'true');
            nameField.setAttribute('aria-describedby', 'error-reg-name');
            if (!firstInvalid) firstInvalid = nameField;
            isValid = false;
        } else if (name.length < 2 || name.length > 100) {
            if (errorName) { errorName.textContent = 'Full Name must be between 2 and 100 characters.'; errorName.style.display = 'block'; }
            nameField.setAttribute('aria-invalid', 'true');
            nameField.setAttribute('aria-describedby', 'error-reg-name');
            if (!firstInvalid) firstInvalid = nameField;
            isValid = false;
        } else if (!nameRegex.test(name)) {
            if (errorName) { errorName.textContent = 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.'; errorName.style.display = 'block'; }
            nameField.setAttribute('aria-invalid', 'true');
            nameField.setAttribute('aria-describedby', 'error-reg-name');
            if (!firstInvalid) firstInvalid = nameField;
            isValid = false;
        }

        if (!email) {
            if (errorEmail) { errorEmail.textContent = 'Email address is required.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-reg-email');
            if (!firstInvalid) firstInvalid = emailField;
            isValid = false;
        } else if (!emailRegex.test(email)) {
            if (errorEmail) { errorEmail.textContent = 'Please enter a valid email address.'; errorEmail.style.display = 'block'; }
            emailField.setAttribute('aria-invalid', 'true');
            emailField.setAttribute('aria-describedby', 'error-reg-email');
            if (!firstInvalid) firstInvalid = emailField;
            isValid = false;
        }

        if (!mobile) {
            if (errorMobile) { errorMobile.textContent = 'Mobile number is required.'; errorMobile.style.display = 'block'; }
            mobileField.setAttribute('aria-invalid', 'true');
            mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
            if (!firstInvalid) firstInvalid = mobileField;
            isValid = false;
        } else if (!mobileRegex.test(mobile)) {
            if (errorMobile) { errorMobile.textContent = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).'; errorMobile.style.display = 'block'; }
            mobileField.setAttribute('aria-invalid', 'true');
            mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
            if (!firstInvalid) firstInvalid = mobileField;
            isValid = false;
        } else if (/^(.)\1{9}$/.test(mobile)) {
            if (errorMobile) { errorMobile.textContent = 'Obvious placeholder/test numbers are not allowed.'; errorMobile.style.display = 'block'; }
            mobileField.setAttribute('aria-invalid', 'true');
            mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
            if (!firstInvalid) firstInvalid = mobileField;
            isValid = false;
        } else {
            var placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
            if (placeholders.indexOf(mobile) !== -1) {
                if (errorMobile) { errorMobile.textContent = 'Obvious placeholder/test numbers are not allowed.'; errorMobile.style.display = 'block'; }
                mobileField.setAttribute('aria-invalid', 'true');
                mobileField.setAttribute('aria-describedby', 'error-reg-mobile');
                if (!firstInvalid) firstInvalid = mobileField;
                isValid = false;
            }
        }

        if (!password) {
            if (errorPwd) { errorPwd.textContent = 'Password is required.'; errorPwd.style.display = 'block'; }
            pwdField.setAttribute('aria-invalid', 'true');
            pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength error-reg-pwd');
            if (!firstInvalid) firstInvalid = pwdField;
            isValid = false;
        } else if (password.length < 8) {
            if (errorPwd) { errorPwd.textContent = 'Password must be at least 8 characters long.'; errorPwd.style.display = 'block'; }
            pwdField.setAttribute('aria-invalid', 'true');
            pwdField.setAttribute('aria-describedby', 'cnmRegPwdStrength error-reg-pwd');
            if (!firstInvalid) firstInvalid = pwdField;
            isValid = false;
        }

        var dobField = document.getElementById('reg-dob');
        var errorDob = document.getElementById('error-reg-dob');
        var guardianNameField = document.getElementById('reg-guardian-name');
        var guardianEmailField = document.getElementById('reg-guardian-email');
        var errorGuardianName = document.getElementById('error-reg-guardian-name');
        var errorGuardianEmail = document.getElementById('error-reg-guardian-email');
        var legalCheckbox = document.getElementById('reg-accept-legal');
        var errorLegal = document.getElementById('error-reg-legal');

        if (errorDob) { errorDob.style.display = 'none'; errorDob.textContent = ''; }
        if (errorGuardianName) { errorGuardianName.style.display = 'none'; errorGuardianName.textContent = ''; }
        if (errorGuardianEmail) { errorGuardianEmail.style.display = 'none'; errorGuardianEmail.textContent = ''; }
        if (errorLegal) { errorLegal.style.display = 'none'; errorLegal.textContent = ''; }

        if (dobField && dobField.value) {
            var minorCheck = root.isMinorDob(dobField.value);
            if (minorCheck === null) {
                if (errorDob) { errorDob.textContent = 'Please enter a valid Date of Birth.'; errorDob.style.display = 'block'; }
                if (!firstInvalid) firstInvalid = dobField;
                isValid = false;
            } else if (minorCheck === true) {
                var gName = guardianNameField ? guardianNameField.value.trim() : '';
                var gEmail = guardianEmailField ? guardianEmailField.value.trim() : '';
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
    };

    // Onboarding wizard globals
    var obCurrentStep = 1;
    var obTotalSteps = 5;
    var CNM_OB_DREAM_PRESETS = {
        JEE: ['IIT Bombay', 'IIT Delhi', 'IIT Madras', 'NIT Trichy'],
        NEET: ['AIIMS New Delhi', 'JIPMER Puducherry', 'AFMC Pune', 'MAMC New Delhi']
    };

    root.cnmObSetLang = function (lang) {
        ['en', 'hi'].forEach(function (l) {
            var card = document.getElementById('card-lang-' + l);
            if (card) card.classList.toggle('is-selected', l === lang);
        });
        if (root.CNM_I18N && typeof root.CNM_I18N.setLang === 'function') {
            root.CNM_I18N.setLang(lang, { persist: true });
        }
    };

    root.cnmObSetTheme = function (theme) {
        ['dark', 'light'].forEach(function (t) {
            var card = document.getElementById('card-theme-' + t);
            if (card) card.classList.toggle('is-selected', t === theme);
        });
        if (document.documentElement) {
            document.documentElement.setAttribute('data-cnm-theme', theme);
        }
    };

    root.cnmObPickRank = function (rank) {
        var el = document.getElementById('field-target-rank');
        if (el) el.value = String(rank);
    };

    root.cnmObPickDream = function (name) {
        var el = document.getElementById('field-dream-college');
        if (el) el.value = name;
    };

    root.cnmObSetDest = function (dest) {
        ['today', 'reconnect', 'rank_snapshot'].forEach(function (d) {
            var card = document.getElementById('card-dest-' + d);
            if (card) card.classList.toggle('is-selected', d === dest);
        });
    };

    root.refreshOnboardingSummary = function () {
        var examEl = document.querySelector('input[name="target_exam"]:checked');
        var clsEl = document.querySelector('input[name="class"]:checked');
        var yrEl = document.getElementById('field-target-year');
        var rkEl = document.getElementById('field-target-rank');
        var dhEl = document.getElementById('field-daily-hours');
        var smEl = document.getElementById('field-sprint-mins');

        var sExam = document.getElementById('cnmObSumExam');
        var sCls = document.getElementById('cnmObSumClass');
        var sRk = document.getElementById('cnmObSumRank');
        var sRhy = document.getElementById('cnmObSumRhythm');
        if (sExam) sExam.textContent = (examEl ? examEl.value : 'JEE') + ' ' + (yrEl ? yrEl.value : '');
        if (sCls) sCls.textContent = clsEl ? clsEl.value : '12';
        if (sRk) sRk.textContent = 'AIR \u2264 ' + (rkEl ? rkEl.value : '1000');
        if (sRhy) sRhy.textContent = (dhEl ? dhEl.value : '4') + 'h/day · ' + (smEl ? smEl.value : '25') + 'm sprint';
    };

    root.syncDreamInstitutePresets = function (selectedExam) {
        var examKey = String(selectedExam || 'JEE').toUpperCase() === 'NEET' ? 'NEET' : 'JEE';
        var presets = CNM_OB_DREAM_PRESETS[examKey];
        var oppositePresets = CNM_OB_DREAM_PRESETS[examKey === 'NEET' ? 'JEE' : 'NEET'];
        var chipContainer = document.getElementById('cnmObDreamChips');
        var dreamInput = document.getElementById('field-dream-college');

        if (dreamInput) {
            dreamInput.placeholder = examKey === 'NEET' ? 'e.g. AIIMS New Delhi' : 'e.g. IIT Bombay';
            var curVal = (dreamInput.value || '').trim();
            if (!curVal || oppositePresets.indexOf(curVal) !== -1) {
                dreamInput.value = presets[0];
            }
        }

        if (chipContainer) {
            while (chipContainer.firstChild) {
                chipContainer.removeChild(chipContainer.firstChild);
            }
            presets.forEach(function (inst) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cnm-ob-chip';
                btn.textContent = inst;
                btn.addEventListener('click', function () { root.cnmObPickDream(inst); });
                chipContainer.appendChild(btn);
            });
        }
    };

    root.navigateStep = function (direction) {
        if (direction === 1 && obCurrentStep === 1) {
            var mobileField = document.getElementById('field-mobile');
            var errorEl = document.getElementById('error-onboard-mobile');
            if (errorEl) { errorEl.style.display = 'none'; errorEl.textContent = ''; }
            if (mobileField) {
                mobileField.removeAttribute('aria-invalid');
                mobileField.removeAttribute('aria-describedby');
                var mobile = mobileField.value.replace(/\s+/g, '');
                var mobileRegex = /^[6-9][0-9]{9}$/;
                var mobileError = '';
                if (!mobile) {
                    mobileError = 'Mobile number is required.';
                } else if (!mobileRegex.test(mobile)) {
                    mobileError = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).';
                } else if (/^(.)\1{9}$/.test(mobile)) {
                    mobileError = 'Obvious placeholder/test numbers are not allowed.';
                } else {
                    var placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
                    if (placeholders.indexOf(mobile) !== -1) {
                        mobileError = 'Obvious placeholder/test numbers are not allowed.';
                    }
                }
                if (mobileError) {
                    if (errorEl) { errorEl.textContent = mobileError; errorEl.style.display = 'block'; }
                    mobileField.setAttribute('aria-invalid', 'true');
                    mobileField.setAttribute('aria-describedby', 'error-onboard-mobile');
                    if (typeof mobileField.focus === 'function') mobileField.focus();
                    return;
                }
            }
        }

        var prevStep = document.getElementById('step-' + obCurrentStep);
        if (prevStep) prevStep.style.display = 'none';
        obCurrentStep += direction;
        var nextStep = document.getElementById('step-' + obCurrentStep);
        if (nextStep) nextStep.style.display = 'block';
        if (obCurrentStep === 4) {
            var chosenExamEl = document.querySelector('input[name="target_exam"]:checked');
            root.syncDreamInstitutePresets(chosenExamEl ? chosenExamEl.value : 'JEE');
        }

        var progressPercent = ((obCurrentStep - 1) / (obTotalSteps - 1)) * 100;
        var pLine = document.getElementById('progress-line');
        if (pLine) pLine.style.width = progressPercent + '%';

        var stepNames = ['Profile & Comfort', 'Exam', 'Class & Year', 'Goal & Study Rhythm', 'Ready'];
        var stepBadge = document.getElementById('cnmOnboardStepBadge');
        if (stepBadge) {
            stepBadge.textContent = 'Student Setup · Step ' + obCurrentStep + ' of ' + obTotalSteps + ' · ' + (stepNames[obCurrentStep - 1] || 'Setup');
        }

        for (var i = 1; i <= obTotalSteps; i++) {
            var ind = document.getElementById('ind-' + i);
            if (!ind) continue;
            var dot = ind.querySelector('.step-dot');
            var text = ind.querySelector('.cnm-label-small');
            if (i < obCurrentStep) {
                if (dot) { dot.style.background = 'var(--cnm-status-success)'; dot.style.borderColor = 'var(--cnm-status-success)'; dot.style.color = 'var(--cnm-black)'; }
                if (text) text.style.color = 'var(--cnm-status-success)';
            } else if (i === obCurrentStep) {
                if (dot) { dot.style.background = 'var(--cnm-gold)'; dot.style.borderColor = 'var(--cnm-gold)'; dot.style.color = 'var(--cnm-black)'; }
                if (text) text.style.color = 'var(--cnm-gold)';
            } else {
                if (dot) { dot.style.background = 'var(--cnm-surface-elevated)'; dot.style.borderColor = 'var(--cnm-surface-border)'; dot.style.color = 'var(--cnm-ink-primary)'; }
                if (text) text.style.color = 'var(--cnm-ink-secondary)';
            }
        }

        var btnPrev = document.getElementById('btn-prev');
        var btnNext = document.getElementById('btn-next');
        var btnSubmit = document.getElementById('btn-submit');
        if (btnPrev) btnPrev.style.visibility = obCurrentStep === 1 ? 'hidden' : 'visible';
        if (obCurrentStep === obTotalSteps) {
            root.refreshOnboardingSummary();
            if (btnNext) btnNext.style.display = 'none';
            if (btnSubmit) btnSubmit.style.display = 'block';
        } else {
            if (btnNext) btnNext.style.display = 'block';
            if (btnSubmit) btnSubmit.style.display = 'none';
        }
    };

    root.updateRadioSelection = function (selectedExam) {
        ['JEE', 'NEET'].forEach(function (ex) {
            var card = document.getElementById('card-exam-' + ex);
            if (card) card.classList.toggle('is-selected', ex === selectedExam);
        });
        root.syncDreamInstitutePresets(selectedExam);
    };

    root.updateClassSelection = function (selectedClass) {
        ['11', '12', 'Dropper'].forEach(function (c) {
            var card = document.getElementById('card-class-' + c);
            if (card) card.classList.toggle('is-selected', c === selectedClass);
        });
    };

    // =========================================================================
    // 3. DOMContentLoaded Initializers
    // =========================================================================
    onReady(function () {
        // --- A. Student Shell Header Dropdowns ---
        (function initHeaderDropdowns() {
            var openClosers = [];
            function closeAllDropdowns(exceptCloser) {
                for (var i = 0; i < openClosers.length; i++) {
                    if (openClosers[i] !== exceptCloser) openClosers[i]();
                }
            }
            function bindDropdown(wrapId, btnId, menuId) {
                var wrap = document.getElementById(wrapId);
                var btn = document.getElementById(btnId);
                var menu = document.getElementById(menuId);
                if (!wrap || !btn || !menu) return;
                function closeMenu() {
                    menu.hidden = true;
                    btn.setAttribute('aria-expanded', 'false');
                }
                openClosers.push(closeMenu);
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var willOpen = menu.hidden;
                    if (willOpen) closeAllDropdowns(closeMenu);
                    menu.hidden = !willOpen;
                    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                });
                menu.addEventListener('click', function (e) {
                    if (e.target && e.target.closest && e.target.closest('a')) closeMenu();
                });
                document.addEventListener('click', function (e) {
                    if (!wrap.contains(e.target)) closeMenu();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && !menu.hidden) { closeMenu(); btn.focus(); }
                });
            }
            bindDropdown('cnmHeaderProgramsDropdown', 'cnmHeaderProgramsBtn', 'cnmHeaderProgramsMenu');
            bindDropdown('cnmHeaderAccountDropdown', 'cnmHeaderAccountBtn', 'cnmHeaderAccountMenu');
        })();

        // --- B. Login Mobile OTP Sign-In ---
        (function initLoginOtp() {
            var otpCfg = parseJsonEl('cnmAuthOtpCfgJson');
            var tabPassword = document.getElementById('tab-auth-password');
            var tabOtp = document.getElementById('tab-auth-otp');
            var panelPassword = document.getElementById('panel-auth-password');
            var panelOtp = document.getElementById('panel-auth-otp');
            var otpForm = document.getElementById('otp-login-form');
            if (!otpCfg && !tabPassword && !otpForm) return;
            otpCfg = otpCfg || {};

            var otpMobileInput = document.getElementById('otp-mobile');
            var otpCodeInput = document.getElementById('otp-code');
            var errMobile = document.getElementById('error-otp-mobile');
            var errCode = document.getElementById('error-otp-code');
            var statusBanner = document.getElementById('otp-status-banner');
            var btnSend = document.getElementById('btn-send-otp');
            var btnVerify = document.getElementById('btn-verify-otp');
            var btnResend = document.getElementById('btn-resend-otp');
            var btnChange = document.getElementById('btn-change-mobile');
            var sendStep = document.getElementById('otp-send-step');
            var codeStep = document.getElementById('otp-code-step');
            var cooldownTimer = null;

            function activateTab(mode, moveFocus) {
                var isOtp = (mode === 'otp');
                if (tabPassword && tabOtp && panelPassword && panelOtp) {
                    tabPassword.setAttribute('aria-selected', isOtp ? 'false' : 'true');
                    tabPassword.setAttribute('tabindex', isOtp ? '-1' : '0');
                    tabOtp.setAttribute('aria-selected', isOtp ? 'true' : 'false');
                    tabOtp.setAttribute('tabindex', isOtp ? '0' : '-1');
                    panelPassword.hidden = isOtp;
                    panelOtp.hidden = !isOtp;
                    if (moveFocus) (isOtp ? tabOtp : tabPassword).focus();
                }
            }

            if (tabPassword && tabOtp) {
                tabPassword.addEventListener('click', function () { activateTab('password', false); });
                tabOtp.addEventListener('click', function () { activateTab('otp', false); });
                [tabPassword, tabOtp].forEach(function (tabEl) {
                    tabEl.addEventListener('keydown', function (e) {
                        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                            e.preventDefault();
                            activateTab(tabEl === tabPassword ? 'otp' : 'password', true);
                        }
                    });
                });
            }

            function setStatus(kind, msg) {
                if (!statusBanner) return;
                statusBanner.className = 'cnm-otp-status';
                statusBanner.textContent = '';
                if (!msg) return;
                statusBanner.textContent = msg;
                statusBanner.className = 'cnm-otp-status ' + (kind === 'error' ? 'is-error' : 'is-info');
            }

            function clearOtpFieldErrors() {
                if (errMobile) { errMobile.style.display = 'none'; errMobile.textContent = ''; }
                if (errCode) { errCode.style.display = 'none'; errCode.textContent = ''; }
                if (otpMobileInput) { otpMobileInput.removeAttribute('aria-invalid'); otpMobileInput.removeAttribute('aria-describedby'); }
                if (otpCodeInput) { otpCodeInput.removeAttribute('aria-invalid'); otpCodeInput.removeAttribute('aria-describedby'); }
            }

            function normalizeClientMobile(raw) {
                var cleaned = String(raw || '').replace(/[\s\-().]+/g, '');
                if (cleaned.indexOf('+91') === 0) cleaned = cleaned.slice(3);
                else if (cleaned.indexOf('0091') === 0) cleaned = cleaned.slice(4);
                else if (cleaned.length === 12 && cleaned.indexOf('91') === 0) cleaned = cleaned.slice(2);
                else if (cleaned.length === 11 && cleaned.indexOf('0') === 0) cleaned = cleaned.slice(1);
                return /^[6-9]\d{9}$/.test(cleaned) ? cleaned : '';
            }

            function startCooldown(seconds) {
                if (cooldownTimer) { root.clearInterval(cooldownTimer); cooldownTimer = null; }
                var remaining = Math.max(1, parseInt(seconds, 10) || 60);
                if (!btnResend) return;
                btnResend.disabled = true;
                btnResend.textContent = 'Resend OTP (' + remaining + 's)';
                cooldownTimer = root.setInterval(function () {
                    remaining -= 1;
                    if (remaining <= 0) {
                        root.clearInterval(cooldownTimer);
                        cooldownTimer = null;
                        btnResend.disabled = false;
                        btnResend.textContent = 'Resend OTP';
                    } else {
                        btnResend.textContent = 'Resend OTP (' + remaining + 's)';
                    }
                }, 1000);
            }

            function requestOtp() {
                clearOtpFieldErrors();
                setStatus('', '');
                var normalized = normalizeClientMobile(otpMobileInput ? otpMobileInput.value : '');
                if (!normalized) {
                    if (errMobile) {
                        errMobile.textContent = 'Please enter a valid 10-digit Indian mobile number starting with 6\u20139.';
                        errMobile.style.display = 'block';
                    }
                    if (otpMobileInput) {
                        otpMobileInput.setAttribute('aria-invalid', 'true');
                        otpMobileInput.setAttribute('aria-describedby', 'error-otp-mobile');
                        otpMobileInput.focus();
                    }
                    return;
                }
                if (btnSend) { btnSend.disabled = true; btnSend.textContent = 'Sending OTP...'; }
                if (btnResend) { btnResend.disabled = true; }

                root.fetch(otpCfg.sendUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CNM-OTP-Nonce': otpCfg.nonce,
                        'X-WP-Nonce': (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : otpCfg.nonce
                    },
                    body: JSON.stringify({ mobile: normalized, nonce: otpCfg.nonce })
                })
                    .then(function (res) {
                        return res.json().catch(function () { return {}; }).then(function (data) {
                            return { ok: res.ok, status: res.status, data: data };
                        });
                    })
                    .then(function (result) {
                        if (result.ok && result.data && result.data.ok) {
                            setStatus('info', result.data.message || 'If this mobile number is linked to an account, a 6-digit OTP has been sent.');
                            if (sendStep) sendStep.hidden = true;
                            if (codeStep) codeStep.hidden = false;
                            if (otpMobileInput) otpMobileInput.readOnly = true;
                            startCooldown(result.data.cooldown_seconds || 60);
                            if (otpCodeInput) otpCodeInput.focus();
                        } else {
                            var msg = (result.data && result.data.message) ? result.data.message : 'Unable to send OTP right now. Please try again.';
                            setStatus('error', msg);
                            if (result.data && result.data.retry_after) startCooldown(result.data.retry_after);
                        }
                    })
                    .catch(function () {
                        setStatus('error', 'Network error while requesting OTP. Check your connection and try again.');
                    })
                    .finally(function () {
                        if (btnSend) { btnSend.disabled = false; btnSend.textContent = 'Send 6-Digit OTP'; }
                    });
            }

            if (btnSend) btnSend.addEventListener('click', requestOtp);
            if (btnResend) btnResend.addEventListener('click', requestOtp);
            if (btnChange) {
                btnChange.addEventListener('click', function () {
                    if (sendStep) sendStep.hidden = false;
                    if (codeStep) codeStep.hidden = true;
                    if (otpMobileInput) { otpMobileInput.readOnly = false; otpMobileInput.focus(); }
                    if (otpCodeInput) otpCodeInput.value = '';
                    setStatus('', '');
                    clearOtpFieldErrors();
                });
            }
            if (otpForm) {
                otpForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (codeStep && codeStep.hidden) { requestOtp(); return; }
                    clearOtpFieldErrors();
                    setStatus('', '');
                    var normalized = normalizeClientMobile(otpMobileInput ? otpMobileInput.value : '');
                    var otpVal = String(otpCodeInput ? otpCodeInput.value : '').replace(/\s+/g, '');
                    if (!normalized) {
                        if (errMobile) { errMobile.textContent = 'Please enter a valid 10-digit Indian mobile number.'; errMobile.style.display = 'block'; }
                        return;
                    }
                    if (!/^\d{6}$/.test(otpVal)) {
                        if (errCode) { errCode.textContent = 'Please enter the 6-digit numeric OTP.'; errCode.style.display = 'block'; }
                        if (otpCodeInput) {
                            otpCodeInput.setAttribute('aria-invalid', 'true');
                            otpCodeInput.setAttribute('aria-describedby', 'error-otp-code');
                            otpCodeInput.focus();
                        }
                        return;
                    }
                    if (btnVerify) { btnVerify.disabled = true; btnVerify.textContent = 'Verifying...'; }

                    root.fetch(otpCfg.verifyUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CNM-OTP-Nonce': otpCfg.nonce,
                            'X-WP-Nonce': (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : otpCfg.nonce
                        },
                        body: JSON.stringify({
                            mobile: normalized,
                            otp: otpVal,
                            redirect_to: otpCfg.redirectTo || '',
                            nonce: otpCfg.nonce
                        })
                    })
                        .then(function (res) {
                            return res.json().catch(function () { return {}; }).then(function (data) {
                                return { ok: res.ok, status: res.status, data: data };
                            });
                        })
                        .then(function (result) {
                            if (result.ok && result.data && result.data.ok) {
                                setStatus('info', 'Verified! Opening your study workspace...');
                                root.location.assign(result.data.redirect_url || '/dashboard');
                            } else {
                                var msg = (result.data && result.data.message) ? result.data.message : 'Invalid or expired OTP. Please try again.';
                                setStatus('error', msg);
                                if (otpCodeInput) otpCodeInput.focus();
                            }
                        })
                        .catch(function () {
                            setStatus('error', 'Network error while verifying OTP. Please check your connection and try again.');
                        })
                        .finally(function () {
                            if (btnVerify) { btnVerify.disabled = false; btnVerify.textContent = 'Verify & Sign In'; }
                        });
                });
            }
        })();

        // --- C. Register Minor DOB & Password Strength ---
        (function initRegisterFields() {
            var dobEl = document.getElementById('reg-dob');
            var guardianWrap = document.getElementById('cnm-guardian-fields');
            if (dobEl && guardianWrap) {
                var syncMinorFields = function () {
                    var minor = root.isMinorDob(dobEl.value);
                    guardianWrap.style.display = minor === true ? 'flex' : 'none';
                };
                dobEl.addEventListener('change', syncMinorFields);
                dobEl.addEventListener('input', syncMinorFields);
            }

            var pwdInput = document.getElementById('reg-pwd');
            var labelEl = document.getElementById('cnmRegPwdStrengthLabel');
            var segs = [
                document.getElementById('cnmPwdSeg1'),
                document.getElementById('cnmPwdSeg2'),
                document.getElementById('cnmPwdSeg3'),
                document.getElementById('cnmPwdSeg4')
            ];
            if (!pwdInput || !labelEl) return;

            pwdInput.addEventListener('input', function () {
                var val = pwdInput.value || '';
                var score = 0;
                if (val.length >= 8) score++;
                if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
                if (/[0-9]/.test(val)) score++;
                if (/[^A-Za-z0-9]/.test(val)) score++;

                var levels = [
                    { cls: '', text: 'Min 8 characters — mix uppercase, numbers & symbols' },
                    { cls: 'is-weak', text: 'Weak — reach 8+ characters with letters & numbers' },
                    { cls: 'is-fair', text: 'Fair — add uppercase or a symbol to harden' },
                    { cls: 'is-strong', text: 'Strong — good protection for your dashboard' },
                    { cls: 'is-elite', text: 'Elite — strong passphrase locked' }
                ];
                var activeCount = val.length === 0 ? 0 : Math.max(1, score);
                var cfg = levels[activeCount];
                segs.forEach(function (seg, idx) {
                    if (!seg) return;
                    seg.className = 'cnm-reg-pwd-seg' + (idx < activeCount && cfg.cls ? ' ' + cfg.cls : '');
                });
                labelEl.textContent = cfg.text;
                labelEl.className = 'cnm-reg-pwd-label' + (cfg.cls ? ' ' + cfg.cls : '');
            });
        })();

        // --- D. Checkout Razorpay & Live GST Breakdown ---
        (function initCheckout() {
            var chkCfg = parseJsonEl('cnmCheckoutCfgJson');
            if (!chkCfg) return;
            var offerCode = chkCfg.offerCode || '';
            var offerAmountPaise = Number(chkCfg.offerAmountPaise || 0);
            var supplierState = chkCfg.supplierState || '';
            var gatewayKey = chkCfg.gatewayKey || '';
            var ordersRestUrl = chkCfg.ordersRestUrl || '';
            var restNonce = chkCfg.restNonce || '';
            var studentScope = chkCfg.studentScope || 'guest';

            function fmtInr(paise) {
                return '\u20B9' + (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function updateLiveGstBreakdown() {
                var stateEl = document.getElementById('chk-buyer-state');
                var selectedState = stateEl ? stateEl.value : supplierState;
                var isIntra = selectedState.toLowerCase().trim() === supplierState.toLowerCase().trim();
                var taxable = Math.round((offerAmountPaise * 10000) / 11800);
                var gstTotal = offerAmountPaise - taxable;
                var cgst = Math.floor(gstTotal / 2);
                var sgst = gstTotal - cgst;

                var elTax = document.getElementById('gstTaxableVal');
                var elCgst = document.getElementById('gstCgstVal');
                var elSgst = document.getElementById('gstSgstVal');
                var elIgst = document.getElementById('gstIgstVal');
                var rowCgst = document.getElementById('gstCgstRow');
                var rowSgst = document.getElementById('gstSgstRow');
                var rowIgst = document.getElementById('gstIgstRow');

                if (elTax) elTax.textContent = fmtInr(taxable);
                if (isIntra) {
                    if (rowCgst) rowCgst.style.display = 'flex';
                    if (rowSgst) rowSgst.style.display = 'flex';
                    if (rowIgst) rowIgst.style.display = 'none';
                    if (elCgst) elCgst.textContent = fmtInr(cgst);
                    if (elSgst) elSgst.textContent = fmtInr(sgst);
                } else {
                    if (rowCgst) rowCgst.style.display = 'none';
                    if (rowSgst) rowSgst.style.display = 'none';
                    if (rowIgst) rowIgst.style.display = 'flex';
                    if (elIgst) elIgst.textContent = fmtInr(gstTotal);
                }
            }

            var buyerStateSel = document.getElementById('chk-buyer-state');
            if (buyerStateSel) {
                buyerStateSel.addEventListener('change', updateLiveGstBreakdown);
                updateLiveGstBreakdown();
            }

            var actionStorageKey = 'cnm_chk_' + studentScope + '_' + offerCode;
            var checkoutActionId = null;
            try {
                checkoutActionId = sessionStorage.getItem(actionStorageKey);
                if (!checkoutActionId) {
                    checkoutActionId = 'chk_' + studentScope + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
                    sessionStorage.setItem(actionStorageKey, checkoutActionId);
                }
            } catch (e) {
                checkoutActionId = 'chk_' + studentScope + '_' + Date.now();
            }

            var btnPay = document.getElementById('btn-pay');
            var alertBox = document.getElementById('checkout-alert');
            function showAlert(msg) { if (alertBox) { alertBox.textContent = msg; alertBox.style.display = 'block'; } }
            function hideAlert() { if (alertBox) alertBox.style.display = 'none'; }

            async function verifyCallback(orderId, payload) {
                try {
                    var res = await fetch(ordersRestUrl + '/' + orderId + '/verify-browser-callback', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify(payload)
                    });
                    var result = await res.json();
                    if (res.ok && result.success) {
                        try { sessionStorage.removeItem(actionStorageKey); } catch (e) {}
                        root.location.href = result.redirect_url || ('/checkout/result/' + result.order_number);
                    } else {
                        showAlert(result.error || 'Payment verification failed.');
                        if (btnPay) { btnPay.disabled = false; btnPay.textContent = 'Proceed to Secure Payment \u2192'; }
                    }
                } catch (e) {
                    showAlert('Error verifying payment: ' + e.message);
                    if (btnPay) { btnPay.disabled = false; btnPay.textContent = 'Proceed to Secure Payment \u2192'; }
                }
            }

            if (btnPay) {
                btnPay.addEventListener('click', async function () {
                    hideAlert();
                    btnPay.disabled = true;
                    btnPay.textContent = 'Initiating Secure Order...';
                    try {
                        var beneficiaryEl = document.getElementById('chk-beneficiary-student');
                        var stateEl = document.getElementById('chk-buyer-state');
                        var gstinEl = document.getElementById('chk-buyer-gstin');
                        var reqPayload = {
                            offer_code: offerCode,
                            action_id: checkoutActionId,
                            buyer_state: stateEl ? stateEl.value : supplierState,
                            buyer_gstin: gstinEl ? gstinEl.value.trim().toUpperCase() : ''
                        };
                        if (beneficiaryEl && beneficiaryEl.value) {
                            reqPayload.beneficiary_student_id = parseInt(beneficiaryEl.value, 10);
                        }
                        var res = await fetch(ordersRestUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify(reqPayload)
                        });
                        var order = await res.json();
                        if (!res.ok) {
                            showAlert(order.error || 'Failed to initiate order. Please try again.');
                            btnPay.disabled = false;
                            btnPay.textContent = 'Proceed to Secure Payment \u2192';
                            return;
                        }
                        if (order.already_admitted && order.redirect_url) {
                            try { sessionStorage.removeItem(actionStorageKey); } catch (e) {}
                            root.location.href = order.redirect_url;
                            return;
                        }
                        if (typeof root.Razorpay !== 'undefined' && gatewayKey) {
                            var rzp = new root.Razorpay({
                                key: gatewayKey,
                                amount: order.amount,
                                currency: order.currency,
                                name: 'CNM Academic Portal',
                                description: 'Enrolment \u2014 ' + offerCode,
                                order_id: order.gateway_order_id,
                                modal: {
                                    ondismiss: function () {
                                        btnPay.disabled = false;
                                        btnPay.textContent = 'Proceed to Secure Payment \u2192';
                                        showAlert('Payment checkout was dismissed. You can retry whenever ready.');
                                    }
                                },
                                handler: async function (response) {
                                    btnPay.textContent = 'Verifying Payment...';
                                    await verifyCallback(order.order_id, {
                                        gateway_payment_id: response.razorpay_payment_id,
                                        gateway_order_id: response.razorpay_order_id,
                                        gateway_signature: response.razorpay_signature
                                    });
                                },
                                theme: { color: '#F2B84B' }
                            });
                            rzp.on('payment.failed', function (response) {
                                showAlert('Payment failed: ' + ((response.error && response.error.description) || 'Transaction declined.'));
                                btnPay.disabled = false;
                                btnPay.textContent = 'Proceed to Secure Payment \u2192';
                            });
                            rzp.open();
                        } else {
                            showAlert('Razorpay checkout library could not be loaded. Please refresh or contact support.');
                            btnPay.disabled = false;
                            btnPay.textContent = 'Proceed to Secure Payment \u2192';
                        }
                    } catch (err) {
                        showAlert('Network error: ' + err.message);
                        btnPay.disabled = false;
                        btnPay.textContent = 'Proceed to Secure Payment \u2192';
                    }
                });
            }
        })();

        // --- E. Student Privacy Hub (DPDP Export/Erasure/Resend) ---
        (function initPrivacyHub() {
            var privCfg = parseJsonEl('cnmPrivacyHubCfgJson');
            if (!privCfg) return;
            var restBase = privCfg.restBase || '';
            var restNonce = privCfg.restNonce || '';

            function notify(msg, tone) {
                if (root.CNMUI && typeof root.CNMUI.toast === 'function') {
                    root.CNMUI.toast(msg, tone || 'info');
                }
                var box = document.getElementById('cnmPrivAlert');
                if (box) {
                    box.textContent = msg;
                    box.style.display = 'block';
                    box.style.background = tone === 'error' ? 'var(--cnm-status-error-bg)' : 'var(--cnm-status-success-bg)';
                    box.style.color = tone === 'error' ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)';
                    box.style.border = '1px solid ' + (tone === 'error' ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)');
                }
            }

            var btnExport = document.getElementById('cnmBtnExportJson');
            if (btnExport) {
                btnExport.addEventListener('click', async function () {
                    btnExport.disabled = true;
                    try {
                        var res = await fetch(restBase + '/export', { method: 'GET', headers: { 'X-WP-Nonce': restNonce } });
                        var data = await res.json();
                        if (!res.ok || !data.success) { notify(data.error || 'Could not export personal data.', 'error'); return; }
                        var blob = new Blob([JSON.stringify(data.export, null, 2)], { type: 'application/json;charset=utf-8;' });
                        var url = URL.createObjectURL(blob);
                        var a = document.createElement('a');
                        a.href = url;
                        a.download = 'cnm-dpdp-personal-data-export.json';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        URL.revokeObjectURL(url);
                        notify('Personal data JSON archive downloaded.', 'success');
                    } catch (e) {
                        notify('Network error exporting personal data.', 'error');
                    } finally {
                        btnExport.disabled = false;
                    }
                });
            }

            var btnErasure = document.getElementById('cnmBtnSubmitErasure');
            if (btnErasure) {
                btnErasure.addEventListener('click', async function () {
                    var reqEl = document.getElementById('cnmPrivacyReqType');
                    var notesEl = document.getElementById('cnmPrivacyReqNotes');
                    var reqType = reqEl ? reqEl.value : 'erasure';
                    var notes = notesEl ? notesEl.value.trim() : '';
                    var confirmText = reqType === 'erasure'
                        ? 'Submit an official DPDP Data Erasure request? Our Data Protection Officer will process deletion of personal records (anonymizing statutory GST tax invoices) within 72 hours.'
                        : 'Submit a DPDP Data Correction request to our Data Protection Officer?';
                    var ok = (root.CNMUI && typeof root.CNMUI.confirm === 'function')
                        ? await root.CNMUI.confirm(confirmText, { title: 'Confirm DPDP Privacy Request', confirmText: 'Submit Request', cancelText: 'Cancel', tone: reqType === 'erasure' ? 'danger' : 'info' })
                        : true;
                    if (!ok) return;

                    btnErasure.disabled = true;
                    try {
                        var res = await fetch(restBase + '/erasure-request', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify({ request_type: reqType, notes: notes })
                        });
                        var data = await res.json();
                        if (res.ok && data.success) {
                            notify(data.message || 'Privacy request submitted.', 'success');
                            setTimeout(function () { root.location.reload(); }, 900);
                        } else {
                            notify(data.error || 'Could not submit privacy request.', 'error');
                        }
                    } catch (e) {
                        notify('Network error submitting privacy request.', 'error');
                    } finally {
                        btnErasure.disabled = false;
                    }
                });
            }

            var btnResend = document.getElementById('cnmBtnResendParental');
            if (btnResend) {
                btnResend.addEventListener('click', async function () {
                    var gNameEl = document.getElementById('cnmPcGuardianName');
                    var gEmailEl = document.getElementById('cnmPcGuardianEmail');
                    var gName = gNameEl ? gNameEl.value.trim() : '';
                    var gEmail = gEmailEl ? gEmailEl.value.trim() : '';
                    btnResend.disabled = true;
                    try {
                        var res = await fetch(restBase + '/parental-consent/resend', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify({ guardian_name: gName, guardian_email: gEmail })
                        });
                        var data = await res.json();
                        if (res.ok && data.success) {
                            notify(data.message || 'Verification link sent.', 'success');
                            setTimeout(function () { root.location.reload(); }, 900);
                        } else {
                            notify(data.error || 'Could not send verification link.', 'error');
                        }
                    } catch (e) {
                        notify('Network error dispatching verification link.', 'error');
                    } finally {
                        btnResend.disabled = false;
                    }
                });
            }
        })();

        // --- F. Feedback Modal ---
        (function initFeedbackModal() {
            var fbCfg = parseJsonEl('cnmFeedbackCfgJson');
            var trigger = document.getElementById('cnmFeedbackTrigger');
            if (!fbCfg && !trigger) return;
            fbCfg = fbCfg || {};
            var nonce = fbCfg.nonce || '';
            var apiBase = fbCfg.apiBase || '/wp-json/cnm-dashboard/v2';

            function openModal() {
                var modal = document.getElementById('cnmFeedbackModal');
                if (!modal) return;
                modal.style.display = 'flex';
                modal.removeAttribute('aria-hidden');
                var pageCtx = document.getElementById('cnmFeedbackPageContext');
                if (pageCtx) pageCtx.textContent = root.location.hash ? root.location.hash.substring(1) : 'Dashboard Overview';
                fetch(apiBase + '/telemetry', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify({ event_type: 'feedback_modal_open', data: { hash: root.location.hash } })
                }).catch(function () {});
            }

            function closeModal() {
                var modal = document.getElementById('cnmFeedbackModal');
                if (!modal) return;
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                var f = document.getElementById('cnmFeedbackForm');
                var s = document.getElementById('cnmFeedbackSuccess');
                if (f) f.style.display = 'flex';
                if (s) s.style.display = 'none';
            }

            if (trigger) trigger.addEventListener('click', openModal);
            var closeBtn = document.getElementById('cnmFeedbackClose');
            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            var cancelBtn = document.getElementById('cnmFeedbackCancel');
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
            var doneBtn = document.getElementById('cnmFeedbackDone');
            if (doneBtn) doneBtn.addEventListener('click', closeModal);

            var form = document.getElementById('cnmFeedbackForm');
            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var submitBtn = document.getElementById('cnmFeedbackSubmit');
                    if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Submitting...'; }
                    var type = document.getElementById('cnmFeedbackType').value;
                    var comment = document.getElementById('cnmFeedbackComment').value;
                    var context = root.location.hash ? root.location.hash.substring(1) : 'dashboard';

                    fetch(apiBase + '/feedback', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                        body: JSON.stringify({ feedback_type: type, comment: comment, page_context: context })
                    })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = 'Submit Feedback'; }
                            if (res.success) {
                                document.getElementById('cnmFeedbackForm').style.display = 'none';
                                document.getElementById('cnmFeedbackSuccess').style.display = 'block';
                                document.getElementById('cnmFeedbackComment').value = '';
                            }
                        })
                        .catch(function () {
                            if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = 'Submit Feedback'; }
                        });
                });
            }
        })();

        // --- G. AI Coach Widget ---
        (function initAiCoachWidget() {
            var widget = document.getElementById('aiCoachWidget');
            var cfg = parseJsonEl('cnmAiCoachCfgJson');
            if (!widget || !cfg) return;

            fetch(cfg.apiUrl, { headers: { 'X-WP-Nonce': cfg.nonce || '' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    var skel = document.getElementById('aiCoachSkeleton');
                    if (skel) skel.style.display = 'none';
                    if (!res.success || !res.advice) return;
                    var advice = res.advice;
                    var hl = document.getElementById('aiCoachHeadline');
                    if (hl) hl.textContent = advice.headline || 'Target your weak topics today to maximize your predicted rank.';

                    var prioritiesEl = document.getElementById('aiCoachPriorities');
                    if (prioritiesEl) {
                        prioritiesEl.innerHTML = '';
                        (advice.daily_priorities || []).forEach(function (p, i) {
                            var item = document.createElement('div');
                            item.className = 'cnm-ai-priority-item';
                            item.innerHTML = '<span class="cnm-text-gold cnm-u-font-bold">0' + (i + 1) + '</span> ' + escapeHtml(p);
                            prioritiesEl.appendChild(item);
                        });
                    }

                    var insightsEl = document.getElementById('aiCoachInsights');
                    if (insightsEl) {
                        insightsEl.innerHTML = '';
                        (advice.insights || []).forEach(function (ins) {
                            var card = document.createElement('div');
                            card.className = 'cnm-ai-insight-card';
                            var btnHtml = ins.action_label
                                ? '<button class="cnm-btn cnm-h-icon-lg cnm-px-2 cnm-fs-xs cnm-bg-gold cnm-text-gold-ink cnm-u-font-bold cnm-border-none cnm-radius-xs cnm-u-cursor-pointer" onclick="cnmNavigateTo(\'' + escapeAttr(ins.action_target || 'dashboard') + '\')">' + escapeHtml(ins.action_label) + '</button>'
                                : '';
                            card.innerHTML = '<div><div class="cnm-ai-insight-title">' + escapeHtml(ins.title || '') + '</div><div class="cnm-ai-insight-desc">' + escapeHtml(ins.description || '') + '</div></div>' + btnHtml;
                            insightsEl.appendChild(card);
                        });
                    }

                    var contentEl = document.getElementById('aiCoachContent');
                    if (contentEl) contentEl.style.display = '';
                })
                .catch(function () {
                    var skel = document.getElementById('aiCoachSkeleton');
                    if (skel) skel.style.display = 'none';
                });
        })();

        // --- H. Journey Widget ---
        (function initJourneyWidget() {
            var widget = document.getElementById('journeyWidget');
            var cfg = parseJsonEl('cnmJourneyWidgetCfgJson');
            if (!widget || !cfg) return;

            var currentCategory = 'all';
            var isLoading = false;
            var nonce = cfg.nonce || '';
            var apiBase = cfg.apiBase || '/wp-json/cnm-dashboard/v1';

            function showEl(id) { var e = document.getElementById(id); if (e) { e.style.display = ''; e.removeAttribute('aria-hidden'); } }
            function hideEl(id) { var e = document.getElementById(id); if (e) { e.style.display = 'none'; e.setAttribute('aria-hidden', 'true'); } }

            function buildEventCard(event, index) {
                var card = document.createElement('div');
                card.className = 'cnm-journey-event-card';
                card.setAttribute('role', 'listitem');
                card.style.animationDelay = (index * 60) + 'ms';
                var dotClass = 'cnm-journey-importance-dot--' + (event.importance || 'low');
                var xpHtml = event.xp_earned ? '<span class="cnm-journey-xp-chip">' + escapeHtml(event.xp_earned) + '</span>' : '';
                var scoreHtml = event.formatted_score ? '<span class="cnm-journey-event-score">' + escapeHtml(event.formatted_score) + '</span>' : '';
                var isCelebration = event.badge && (event.badge.indexOf('Personal Best') !== -1 || event.badge.indexOf('Legend') !== -1 || event.badge.indexOf('Mastery') !== -1 || event.badge.indexOf('Improving') !== -1);
                var badgeHtml = event.badge ? '<span class="cnm-journey-event-badge"' + (isCelebration ? ' data-celebration="true"' : '') + '>' + escapeHtml(event.badge) + '</span>' : '';
                var nextHtml = event.action_recommendation ? '<div class="cnm-journey-action-block cnm-mt-2 cnm-pad-btn-sm cnm-bg-gold-tint cnm-border-l-gold cnm-radius-xs cnm-fs-xs cnm-text-primary cnm-u-font-semi">\uD83D\uDCA1 ' + escapeHtml(event.action_recommendation) + '</div>' : '';

                card.innerHTML =
                    '<div class="cnm-journey-event-icon-box" style="border-color: ' + escapeAttr(event.color || '') + '33;">' +
                        '<span role="img" aria-label="' + escapeAttr(event.category || '') + '">' + (event.icon || '\uD83D\uDCCC') + '</span>' +
                        '<span class="cnm-journey-importance-dot ' + dotClass + '"></span>' +
                    '</div>' +
                    '<div class="cnm-journey-event-body">' +
                        '<div class="cnm-journey-event-title">' + escapeHtml(event.title || '') + '</div>' +
                        '<div class="cnm-journey-event-subtitle">' + escapeHtml(event.subtitle || '') + '</div>' +
                        nextHtml +
                    '</div>' +
                    '<div class="cnm-journey-event-meta">' +
                        '<span class="cnm-journey-event-time">' + escapeHtml(event.formatted_date || '') + '</span>' +
                        scoreHtml + badgeHtml + xpHtml +
                    '</div>';
                return card;
            }

            function renderEvents(events) {
                var container = document.getElementById('journeyEventsContainer');
                if (!container) return;
                if (!events || events.length === 0) { showEl('journeyEmptyState'); return; }
                container.innerHTML = '';
                events.forEach(function (event, index) { container.appendChild(buildEventCard(event, index)); });
                showEl('journeyEventsContainer');
                showEl('journeyWidgetFooter');
                var badge = document.getElementById('journeyWidgetBadge');
                if (badge) { badge.textContent = events.length + ' recent events'; badge.style.opacity = '1'; }
            }

            function loadJourneyWidget(category) {
                if (isLoading) return;
                isLoading = true;
                category = category || currentCategory;
                showEl('journeySkeletonLoader');
                hideEl('journeyEventsContainer');
                hideEl('journeyEmptyState');
                hideEl('journeyErrorState');
                hideEl('journeyWidgetFooter');

                var url = apiBase + '/journey/recent?limit=5&_wpnonce=' + nonce;
                if (category && category !== 'all') url += '&category=' + encodeURIComponent(category);
                fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        isLoading = false;
                        hideEl('journeySkeletonLoader');
                        if (!data.success) { showEl('journeyErrorState'); return; }
                        renderEvents(data.events || []);
                    })
                    .catch(function () {
                        isLoading = false;
                        hideEl('journeySkeletonLoader');
                        showEl('journeyErrorState');
                    });
            }

            root.cnmLoadJourneyWidget = loadJourneyWidget;
            root.cnmOpenJourneyPage = function () { if (typeof root.cnmNavigateTo === 'function') root.cnmNavigateTo('journey'); };

            var pills = document.querySelectorAll('#journeyFilterPills .cnm-pill');
            pills.forEach(function (pill) {
                pill.addEventListener('click', function () {
                    pills.forEach(function (p) { p.classList.remove('cnm-pill--active'); p.setAttribute('aria-selected', 'false'); });
                    this.classList.add('cnm-pill--active');
                    this.setAttribute('aria-selected', 'true');
                    currentCategory = this.getAttribute('data-category');
                    loadJourneyWidget(currentCategory);
                });
            });
            loadJourneyWidget('all');
        })();

        // --- I. Onboarding Checklist Card ---
        (function initOnboardingChecklist() {
            var cfg = parseJsonEl('cnmOnboardingChecklistCfgJson');
            var diagForm = document.getElementById('diagResultForm');
            if (!cfg && !diagForm) return;
            cfg = cfg || {};
            var sid = parseInt(cfg.studentId || 0, 10) || 0;
            var restNonceFallback = cfg.nonce || '';
            var diagModalTrapCleanup = null;

            root.getDraftStorageKey = function () { return 'cnm_diag_draft_' + sid; };
            root.setDiagFormLocked = function (locked) {
                ['modal_diag_test_name', 'modal_diag_source', 'modal_diag_stream', 'modal_diag_attempt_date', 'modal_diag_physics', 'modal_diag_chemistry', 'modal_diag_math_bio', 'modal_diag_max_marks'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (!el) return;
                    if (el.tagName === 'SELECT') el.disabled = locked;
                    else el.readOnly = locked;
                    el.style.opacity = locked ? '0.75' : '1';
                    el.style.cursor = locked ? 'not-allowed' : 'auto';
                });
            };
            root.saveDiagDraft = function (exactPayload) {
                var key = root.getDraftStorageKey();
                var existingDraft = {};
                try { existingDraft = JSON.parse(localStorage.getItem(key)) || {}; } catch (e) { existingDraft = {}; }
                var draft = {
                    action_id: existingDraft.action_id || ('diag_log_' + sid + '_' + Date.now()),
                    test_name: document.getElementById('modal_diag_test_name').value,
                    test_source: document.getElementById('modal_diag_source').value,
                    subject_stream: document.getElementById('modal_diag_stream').value,
                    attempt_date: document.getElementById('modal_diag_attempt_date').value,
                    physics_marks: document.getElementById('modal_diag_physics').value,
                    chemistry_marks: document.getElementById('modal_diag_chemistry').value,
                    math_bio_marks: document.getElementById('modal_diag_math_bio').value,
                    max_marks: document.getElementById('modal_diag_max_marks').value,
                    submitted_payload: exactPayload !== undefined ? exactPayload : (existingDraft.submitted_payload || null)
                };
                localStorage.setItem(key, JSON.stringify(draft));
                var abandonBtn = document.getElementById('btnAbandonDiagDraft');
                if (abandonBtn) {
                    abandonBtn.style.display = 'inline-block';
                    if (draft.submitted_payload) abandonBtn.textContent = 'Discard & Start New';
                }
            };
            root.restoreDiagDraft = function () {
                var key = root.getDraftStorageKey();
                var raw = localStorage.getItem(key);
                var dateInput = document.getElementById('modal_diag_attempt_date');
                if (dateInput && !dateInput.value) dateInput.value = new Date().toISOString().slice(0, 10);
                var btnSubmit = document.getElementById('btnSubmitDiagResult');
                var abandonBtn = document.getElementById('btnAbandonDiagDraft');
                var alertBox = document.getElementById('diagModalAlert');
                if (!raw) {
                    root.setDiagFormLocked(false);
                    if (btnSubmit) btnSubmit.textContent = 'Save Logged Diagnostic Result';
                    if (abandonBtn) abandonBtn.style.display = 'none';
                    return false;
                }
                try {
                    var draft = JSON.parse(raw);
                    if (!draft || typeof draft !== 'object') { root.setDiagFormLocked(false); return false; }
                    var sp = draft.submitted_payload;
                    if (sp) {
                        if (sp.test_name !== undefined) document.getElementById('modal_diag_test_name').value = sp.test_name;
                        if (sp.test_source !== undefined) document.getElementById('modal_diag_source').value = sp.test_source;
                        if (sp.subject_stream !== undefined) document.getElementById('modal_diag_stream').value = sp.subject_stream;
                        if (sp.attempt_date) document.getElementById('modal_diag_attempt_date').value = sp.attempt_date;
                        if (sp.physics_marks !== undefined) document.getElementById('modal_diag_physics').value = sp.physics_marks;
                        if (sp.chemistry_marks !== undefined) document.getElementById('modal_diag_chemistry').value = sp.chemistry_marks;
                        if (sp.math_bio_marks !== undefined) document.getElementById('modal_diag_math_bio').value = sp.math_bio_marks;
                        if (sp.max_marks !== undefined) document.getElementById('modal_diag_max_marks').value = sp.max_marks;
                        root.setDiagFormLocked(true);
                        if (btnSubmit) btnSubmit.textContent = 'Retry Saved Submission';
                        if (abandonBtn) { abandonBtn.textContent = 'Discard & Start New'; abandonBtn.style.display = 'inline-block'; }
                        if (alertBox) {
                            alertBox.style.display = 'block';
                            alertBox.style.background = 'var(--cnm-status-warning-bg)';
                            alertBox.style.color = 'var(--cnm-status-warning)';
                            alertBox.textContent = 'Pending submission detected. Form fields are locked to preserve the original payload. Click "Retry Saved Submission" to retry, or "Discard & Start New" to make changes.';
                        }
                        var openBtn = document.getElementById('btnOpenDiagModal');
                        if (openBtn) { openBtn.style.display = 'inline-block'; openBtn.textContent = 'Retry Saved Submission \u2192'; }
                        return true;
                    }
                    root.setDiagFormLocked(false);
                    if (draft.test_name !== undefined) document.getElementById('modal_diag_test_name').value = draft.test_name;
                    if (draft.test_source !== undefined) document.getElementById('modal_diag_source').value = draft.test_source;
                    if (draft.subject_stream !== undefined) document.getElementById('modal_diag_stream').value = draft.subject_stream;
                    if (draft.attempt_date) document.getElementById('modal_diag_attempt_date').value = draft.attempt_date;
                    if (draft.physics_marks !== undefined) document.getElementById('modal_diag_physics').value = draft.physics_marks;
                    if (draft.chemistry_marks !== undefined) document.getElementById('modal_diag_chemistry').value = draft.chemistry_marks;
                    if (draft.math_bio_marks !== undefined) document.getElementById('modal_diag_math_bio').value = draft.math_bio_marks;
                    if (draft.max_marks !== undefined) document.getElementById('modal_diag_max_marks').value = draft.max_marks;
                    if (btnSubmit) btnSubmit.textContent = 'Save Logged Diagnostic Result';
                    if (abandonBtn) { abandonBtn.textContent = 'Abandon Draft / Reset'; abandonBtn.style.display = 'inline-block'; }
                    if (alertBox && (draft.test_name || draft.physics_marks)) {
                        alertBox.style.display = 'block';
                        alertBox.style.background = 'var(--cnm-status-warning-bg)';
                        alertBox.style.color = 'var(--cnm-status-warning)';
                        alertBox.textContent = 'Diagnostic draft restored from your previous session.';
                    }
                    return true;
                } catch (e) { root.setDiagFormLocked(false); return false; }
            };
            root.abandonDiagDraft = function () {
                localStorage.removeItem(root.getDraftStorageKey());
                localStorage.removeItem('cnm_diag_form_action_id_' + sid);
                root.setDiagFormLocked(false);
                var form = document.getElementById('diagResultForm');
                if (form) form.reset();
                var dateInput = document.getElementById('modal_diag_attempt_date');
                if (dateInput) dateInput.value = new Date().toISOString().slice(0, 10);
                var btnSubmit = document.getElementById('btnSubmitDiagResult');
                if (btnSubmit) { btnSubmit.disabled = false; btnSubmit.textContent = 'Save Logged Diagnostic Result'; }
                var abandonBtn = document.getElementById('btnAbandonDiagDraft');
                if (abandonBtn) { abandonBtn.style.display = 'none'; abandonBtn.textContent = 'Abandon Draft / Reset'; }
                var alertBox = document.getElementById('diagModalAlert');
                if (alertBox) {
                    alertBox.style.display = 'block';
                    alertBox.style.background = 'var(--cnm-surface-elevated)';
                    alertBox.style.color = 'var(--cnm-ink-secondary)';
                    alertBox.textContent = 'Diagnostic draft discarded. Ready for a new submission.';
                    setTimeout(function () { alertBox.style.display = 'none'; }, 2000);
                }
            };
            root.openDiagResultModal = function () {
                var modal = document.getElementById('diagResultModal');
                if (modal) {
                    modal.style.display = 'flex';
                    if (root.CNMUI && typeof root.CNMUI.trapFocus === 'function') {
                        diagModalTrapCleanup = root.CNMUI.trapFocus(modal, root.closeDiagResultModal);
                    }
                }
                root.restoreDiagDraft();
            };
            root.closeDiagResultModal = function () {
                var modal = document.getElementById('diagResultModal');
                if (modal) modal.style.display = 'none';
                if (typeof diagModalTrapCleanup === 'function') { diagModalTrapCleanup(); diagModalTrapCleanup = null; }
            };
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    var modal = document.getElementById('diagResultModal');
                    if (modal && modal.style.display !== 'none') root.closeDiagResultModal();
                }
            });
            root.submitDiagResultForm = async function (e) {
                e.preventDefault();
                var btn = document.getElementById('btnSubmitDiagResult');
                var alertBox = document.getElementById('diagModalAlert');
                var abandonBtn = document.getElementById('btnAbandonDiagDraft');
                var key = root.getDraftStorageKey();
                var draft = {};
                try { draft = JSON.parse(localStorage.getItem(key)) || {}; } catch (err) { draft = {}; }

                var name = document.getElementById('modal_diag_test_name').value.trim();
                var source = document.getElementById('modal_diag_source').value;
                var stream = document.getElementById('modal_diag_stream').value;
                var attemptDate = document.getElementById('modal_diag_attempt_date').value || new Date().toISOString().slice(0, 10);
                var maxVal = document.getElementById('modal_diag_max_marks').value.trim();
                var pVal = document.getElementById('modal_diag_physics').value.trim();
                var cVal = document.getElementById('modal_diag_chemistry').value.trim();
                var mbVal = document.getElementById('modal_diag_math_bio').value.trim();
                var max = maxVal !== '' ? parseFloat(maxVal) : 720;
                var p = pVal !== '' ? parseFloat(pVal) : 0;
                var c = cVal !== '' ? parseFloat(cVal) : 0;
                var mb = mbVal !== '' ? parseFloat(mbVal) : 0;
                var scoreObtained = p + c + mb;
                var payload = null;

                if (draft.submitted_payload && draft.action_id) {
                    var sp = draft.submitted_payload;
                    var isExactMatch = (sp.test_name === name) && (sp.test_source === source) && (sp.subject_stream === stream) &&
                        (sp.attempt_date === attemptDate) && (parseFloat(sp.max_marks) === max) && (parseFloat(sp.physics_marks) === p) &&
                        (parseFloat(sp.chemistry_marks) === c) && (parseFloat(sp.math_bio_marks) === mb) &&
                        (Math.abs(parseFloat(sp.score_obtained) - scoreObtained) < 0.001);
                    if (!isExactMatch) {
                        if (alertBox) {
                            alertBox.style.display = 'block';
                            alertBox.style.background = 'var(--cnm-status-error-bg)';
                            alertBox.style.color = 'var(--cnm-error-text)';
                            alertBox.textContent = 'Form values differ from the saved pending submission. Edits are rejected until you click "Discard & Start New".';
                        }
                        if (btn) { btn.disabled = false; btn.textContent = 'Retry Saved Submission'; }
                        if (abandonBtn) { abandonBtn.style.display = 'inline-block'; abandonBtn.textContent = 'Discard & Start New'; }
                        return;
                    }
                    payload = sp;
                } else {
                    payload = {
                        action_id: draft.action_id || ('diag_log_' + sid + '_' + Date.now()),
                        test_type: 'diagnostic', test_scope: 'full_syllabus', test_name: name, max_marks: max,
                        score_obtained: scoreObtained, physics_marks: p, chemistry_marks: c, math_bio_marks: mb,
                        subject_stream: stream, test_source: source, is_manual: 1, attempt_date: attemptDate,
                        submitted_at: new Date().toISOString().replace('T', ' ').slice(0, 19)
                    };
                }

                root.setDiagFormLocked(true);
                root.saveDiagDraft(payload);
                if (btn) { btn.disabled = true; btn.textContent = draft.submitted_payload ? 'Retrying...' : 'Saving...'; }
                var nonce = (root.wpApiSettings && root.wpApiSettings.nonce) || (root.cnm_rest && root.cnm_rest.nonce) || restNonceFallback;
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify(payload)
                    });
                    var data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Failed to log diagnostic result.');
                    localStorage.removeItem(key);
                    localStorage.removeItem('cnm_diag_form_action_id_' + sid);
                    root.setDiagFormLocked(false);
                    if (alertBox) {
                        alertBox.style.display = 'block';
                        alertBox.style.background = 'var(--cnm-status-success-bg)';
                        alertBox.style.color = 'var(--cnm-status-success)';
                        alertBox.textContent = 'Diagnostic result successfully logged! Refreshing...';
                    }
                    setTimeout(function () { root.location.reload(); }, 600);
                } catch (err) {
                    if (alertBox) {
                        alertBox.style.display = 'block';
                        alertBox.style.background = 'var(--cnm-status-error-bg)';
                        alertBox.style.color = 'var(--cnm-status-error)';
                        alertBox.textContent = err.message + ' (Saved submission locked for retry. Click "Discard & Start New" to make changes.)';
                    }
                    if (btn) { btn.disabled = false; btn.textContent = 'Retry Saved Submission'; }
                    if (abandonBtn) { abandonBtn.style.display = 'inline-block'; abandonBtn.textContent = 'Discard & Start New'; }
                    root.setDiagFormLocked(true);
                }
            };
            root.completeFirstMissionAction = async function () {
                var btn = document.getElementById('btnCompleteFirstMission');
                if (btn) { btn.disabled = true; btn.textContent = 'Completing...'; }
                try {
                    var nonce = (root.wpApiSettings && root.wpApiSettings.nonce) || (root.cnm_rest && root.cnm_rest.nonce) || restNonceFallback;
                    await fetch('/wp-json/cnm-dashboard/v1/missions?student_id=' + sid, { headers: { 'X-WP-Nonce': nonce } });
                    var res = await fetch('/wp-json/cnm-dashboard/v1/missions/1/complete', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ student_id: sid })
                    });
                    if (!res.ok) throw new Error('Failed to complete first mission.');
                    root.location.reload();
                } catch (err) {
                    if (root.CNMUI) root.CNMUI.toast(err.message || 'Failed to complete first mission.', 'error');
                    if (btn) { btn.disabled = false; btn.textContent = 'Complete First Mission \u2192'; }
                }
            };
            root.restoreDiagDraft();
        })();

        // --- J. Live Sessions ---
        (function initLiveSessions() {
            var listContainer = document.getElementById('sessionsListContainer');
            var cfg = parseJsonEl('cnmLiveSessionsCfgJson');
            if (!listContainer || !cfg) return;

            var prefsNotif = root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.prefs && root.CNM_STUDENT_PREFS.prefs.notifications;
            if (prefsNotif && prefsNotif.inapp_live_banner === false) {
                var al = document.getElementById('studentLiveAlert');
                if (al) al.setAttribute('data-banner-muted', '1');
            }

            var restNonce = cfg.restNonce || '';
            var currentStudentId = parseInt(cfg.studentId || 0, 10) || 0;
            var allSessions = [];
            var currentTab = 'upcoming';

            root.getReadableProvider = function (provider) {
                var p = (provider || '').toLowerCase();
                if (p.indexOf('zoom') !== -1) return 'Zoom Classroom';
                if (p.indexOf('meet') !== -1 || p.indexOf('google') !== -1) return 'Google Meet';
                if (p.indexOf('teams') !== -1) return 'Microsoft Teams';
                if (p.indexOf('livekit') !== -1 || p.indexOf('live_kit') !== -1) return 'Interactive Live Classroom';
                return provider ? provider.charAt(0).toUpperCase() + provider.slice(1) : 'Live Classroom';
            };
            root.getReadableBatch = function (batchId) {
                if (!batchId) return '';
                var b = batchId.replace(/_/g, ' ').replace(/-/g, ' ');
                return b.replace(/\b[a-z]/g, function (l) { return l.toUpperCase(); }).replace('Batch ', '') + ' Cohort';
            };
            function showAlert(msg, isError) {
                var el = document.getElementById('studentLiveAlert');
                if (!el) return;
                el.style.display = 'block';
                el.className = isError ? 'feedback error' : 'feedback';
                el.style.borderColor = isError ? 'var(--cnm-status-error-border)' : 'var(--cnm-status-success-border)';
                el.style.color = isError ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)';
                el.style.background = isError ? 'var(--cnm-status-error-bg)' : 'var(--cnm-status-success-bg)';
                el.textContent = msg;
                setTimeout(function () { el.style.display = 'none'; }, 4000);
            }
            root.renderCardActions = function (s) {
                var html = '';
                if (s.has_recording || s.has_resources || s.recording_url || (s.resources && s.resources.length > 0)) {
                    html += '<button type="button" id="btnResources_' + s.id + '" onclick="viewResources(' + s.id + ')" class="btn">\uD83D\uDCFC Recording & Resources</button>';
                }
                if (s.is_registered) {
                    var nowUtc = Date.now(), startUtc = new Date(s.start_time_utc).getTime(), endUtc = new Date(s.end_time_utc).getTime(), windowStart = startUtc - (15 * 60 * 1000);
                    if (nowUtc >= windowStart && nowUtc <= endUtc) {
                        html += '<button type="button" id="btnJoinSession_' + s.id + '" onclick="requestJoinLink(' + s.id + ')" class="btn primary cnm-bg-card cnm-bc-success cnm-text-white">Join Session Now \u2192</button>';
                    } else if (nowUtc < windowStart) {
                        html += '<span id="joinWindowNotice_' + s.id + '" class="tag">Joining opens in ' + Math.ceil((windowStart - nowUtc) / 60000) + 'm</span>';
                    } else {
                        html += '<span class="tag cnm-opacity-60">Session Ended</span>';
                    }
                    html += '<button type="button" id="btnCancelReg_' + s.id + '" onclick="cancelRegistration(' + s.id + ')" class="btn text cnm-u-text-error">Cancel Registration</button>';
                } else if (s.is_entitled) {
                    html += s.is_full
                        ? '<button type="button" disabled class="btn cnm-opacity-40 cnm-u-cursor-disabled">Session Full</button>'
                        : '<button type="button" id="btnRegisterSession_' + s.id + '" onclick="registerForSession(' + s.id + ')" class="btn primary">Register for Session</button>';
                }
                return html;
            };
            root.renderSessions = function () {
                var nowUtc = Date.now();
                var filtered = allSessions.filter(function (s) {
                    var endUtc = new Date(s.end_time_utc).getTime();
                    var isEnded = (endUtc <= nowUtc) || (s.status === 'completed' || s.status === 'cancelled');
                    if (currentTab === 'my_registrations') return s.is_registered === true && !isEnded;
                    if (currentTab === 'recordings') return Boolean(s.recording_url || s.has_recording || (Array.isArray(s.resources) && s.resources.length > 0) || s.has_resources);
                    return !isEnded && (s.status === 'scheduled' || s.status === 'live');
                });
                if (filtered.length === 0) {
                    var emptyMsg = currentTab === 'my_registrations' ? 'You have not registered for any upcoming sessions.'
                        : (currentTab === 'recordings' ? 'No session recordings or learning resources are currently published.' : 'No upcoming live sessions found for your enrolled programs.');
                    listContainer.innerHTML = '<div class="card empty cnm-p-10 cnm-u-text-center"><div class="eyebrow cnm-u-mb-2">SCHEDULE EMPTY</div><h2>' + emptyMsg + '</h2><p class="mini">Upcoming masterclasses and revision workshops will appear here automatically.</p></div>';
                    return;
                }
                var html = '';
                filtered.forEach(function (s) {
                    var startUtc = new Date(s.start_time_utc), endUtc = new Date(s.end_time_utc);
                    var localTimeStr = startUtc.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) + ', ' +
                        startUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) + ' - ' + endUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
                    var isEnded = (endUtc.getTime() <= nowUtc) || (s.status === 'completed' || s.status === 'cancelled');
                    var rightStatusBadge = s.is_registered ? '<span class="tag cnm-bg-success-soft cnm-text-success cnm-border-success">\u2713 Registered</span>'
                        : (isEnded ? '<span class="tag cnm-opacity-75">Session Ended</span>'
                        : (s.capacity > 0 ? (s.is_full ? '<span class="tag cnm-text-error cnm-bc-error">\u25CF Full Capacity</span>' : '<span class="tag">' + s.spots_left + ' spots left</span>') : '<span class="tag">Open Capacity</span>'));
                    var tzEl = document.getElementById('studentLocalTz');
                    var detectedTz = (tzEl ? tzEl.textContent.trim() : '').toLowerCase(), sessionTz = (s.timezone || '').toLowerCase();
                    var sameTz = (detectedTz && (detectedTz === sessionTz || (detectedTz === 'asia/calcutta' && sessionTz === 'asia/kolkata') || (detectedTz === 'asia/kolkata' && sessionTz === 'asia/calcutta')));
                    var timeBoxHtml = sameTz
                        ? '<div class="cnm-bg-card cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-fs-sm"><span class="subtle cnm-u-block cnm-mb-1">Scheduled Time (' + escapeHtml(s.timezone) + '):</span><strong class="cnm-text-gold cnm-fs-md">' + escapeHtml(s.formatted_session_time || localTimeStr) + '</strong></div>'
                        : '<div class="cnm-bg-card cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-u-grid cnm-grid-auto-md cnm-u-gap-3 cnm-fs-sm"><div><span class="subtle cnm-u-block cnm-mb-1">Your Local Time:</span><strong class="cnm-text-gold">' + escapeHtml(localTimeStr) + '</strong></div><div><span class="subtle cnm-u-block cnm-mb-1">Session Time (' + escapeHtml(s.timezone) + '):</span><span class="cnm-text-primary">' + escapeHtml(s.formatted_session_time) + '</span></div></div>';
                    html += '<div id="sessionCard_' + s.id + '" class="card cnm-u-flex cnm-u-flex-col cnm-gap-3"><div class="title-row cnm-u-items-start cnm-u-mb-0"><div><div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-mb-2 cnm-u-flex-wrap"><span class="tag gold">' + escapeHtml(s.program_slug.toUpperCase()) + '</span>' + (s.batch_id ? '<span class="tag">' + escapeHtml(root.getReadableBatch(s.batch_id)) + '</span>' : '') + '<span class="tag">' + escapeHtml(root.getReadableProvider(s.meeting_provider)) + '</span></div><h3 class="cnm-mb-2 cnm-fs-lg cnm-u-font-bold cnm-text-primary">' + escapeHtml(s.title) + '</h3><small class="cnm-text-muted">Instructor: <strong class="cnm-text-primary">' + escapeHtml(s.tutor_name) + '</strong></small></div><div class="cnm-u-text-right cnm-u-shrink-0">' + rightStatusBadge + '</div></div>' + timeBoxHtml + (s.description ? '<p class="mini cnm-u-m-0 cnm-leading-normal">' + escapeHtml(s.description) + '</p>' : '') + '<div class="section-head cnm-border-t cnm-pt-3 cnm-u-mb-0 cnm-u-flex-wrap cnm-gap-2"><div>' + (!s.is_entitled ? '<span class="cnm-fs-sm cnm-text-error">Requires active ' + escapeHtml(s.program_slug.toUpperCase()) + ' entitlement</span>' : '') + '</div><div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">' + root.renderCardActions(s) + '</div></div></div>';
                });
                listContainer.innerHTML = html;
            };
            root.switchTab = function (tab) {
                currentTab = tab;
                ['upcoming', 'my_registrations', 'recordings'].forEach(function (t) {
                    var el = document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1).replace('_r', 'R'));
                    if (el) el.classList.toggle('active', t === tab);
                });
                root.renderSessions();
            };
            root.loadStudentSessions = async function () {
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/upcoming', { headers: { 'X-WP-Nonce': restNonce } });
                    var data = await res.json();
                    allSessions = data.sessions || [];
                    root.renderSessions();
                } catch (e) {
                    listContainer.innerHTML = '<div class="card cnm-u-text-center cnm-p-6 cnm-text-error">Failed to load live sessions.</div>';
                }
            };
            root.registerForSession = async function (sessionId) {
                var btn = document.getElementById('btnRegisterSession_' + sessionId);
                if (btn) { btn.disabled = true; btn.textContent = 'Registering...'; }
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/register', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify({ action_id: 'reg_sess_' + sessionId + '_' + currentStudentId + '_' + Date.now() })
                    });
                    var data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Failed to register for session.');
                    showAlert('Successfully registered! Scheduled reminders staged.', false);
                    root.loadStudentSessions();
                } catch (err) {
                    showAlert(err.message, true);
                    if (btn) { btn.disabled = false; btn.textContent = 'Register for Session'; }
                }
            };
            root.cancelRegistration = async function (sessionId) {
                var confirmed = root.CNMUI ? await root.CNMUI.confirm('Are you sure you want to cancel your registration?', { title: 'Cancel Registration', confirmText: 'Cancel Registration', cancelText: 'Keep Seat', danger: true }) : false;
                if (!confirmed) return;
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/cancel-registration', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce } });
                    var data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Failed to cancel registration.');
                    showAlert('Registration cancelled.', false);
                    root.loadStudentSessions();
                } catch (err) { showAlert(err.message, true); }
            };
            root.requestJoinLink = async function (sessionId) {
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/join', { headers: { 'X-WP-Nonce': restNonce } });
                    var data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Cannot retrieve join link.');
                    if (data.can_join && data.meeting_link) root.open(data.meeting_link, '_blank');
                    else if (root.CNMUI) root.CNMUI.toast(data.message || 'Joining link not active yet.', 'info');
                    else showAlert(data.message || 'Joining link not active yet.', false);
                } catch (err) {
                    if (root.CNMUI) root.CNMUI.toast(err.message || 'Cannot retrieve join link.', 'error');
                    else showAlert(err.message || 'Cannot retrieve join link.', true);
                }
            };
            root.viewResources = async function (sessionId) {
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/recording', { headers: { 'X-WP-Nonce': restNonce } });
                    var data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Failed to load resources.');
                    document.getElementById('resModalTitle').textContent = data.title || 'Session Resources';
                    var html = '';
                    if (data.recording_url) {
                        html += '<div class="card cnm-u-mb-4 cnm-p-4 cnm-bg-card cnm-border"><h4 class="cnm-mb-2 cnm-fs-md cnm-text-gold">\uD83C\uDFA5 Session Recording</h4><a href="' + escapeHtml(data.recording_url) + '" target="_blank" class="cnm-text-primary cnm-fs-md cnm-underline">Watch Full Recording \u2192</a>' + (data.recording_passcode ? '<div class="cnm-fs-xs cnm-text-muted cnm-mt-2">Passcode: <code class="cnm-bg-card cnm-border cnm-pad-badge cnm-radius-xs">' + escapeHtml(data.recording_passcode) + '</code></div>' : '') + '</div>';
                    }
                    if (data.resources && data.resources.length > 0) {
                        html += '<div><h4 class="cnm-mb-2 cnm-fs-md cnm-text-gold">\uD83D\uDCC1 Learning Materials & Notes</h4><ul class="cnm-u-m-0 cnm-pl-4 cnm-fs-md cnm-text-muted">';
                        data.resources.forEach(function (r) { html += '<li class="cnm-mb-2"><a href="' + escapeHtml(r.url) + '" target="_blank" class="cnm-text-primary cnm-underline">' + escapeHtml(r.title || 'Resource Link') + '</a>' + (r.type ? ' (' + escapeHtml(r.type) + ')' : '') + '</li>'; });
                        html += '</ul></div>';
                    }
                    if (!data.recording_url && (!data.resources || data.resources.length === 0)) {
                        html = '<div class="cnm-text-muted cnm-fs-md cnm-u-text-center cnm-p-5">No recording or resources have been published yet.</div>';
                    }
                    document.getElementById('resModalContent').innerHTML = html;
                    document.getElementById('studentResourceModal').style.display = 'flex';
                } catch (e) {
                    if (root.CNMUI) root.CNMUI.toast(e.message || 'Failed to load resources.', 'error');
                    else showAlert(e.message || 'Failed to load resources.', true);
                }
            };
            root.closeResourceModal = function () { document.getElementById('studentResourceModal').style.display = 'none'; };

            var tzEl = document.getElementById('studentLocalTz');
            if (tzEl) tzEl.textContent = Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata';
            root.loadStudentSessions();
        })();
    });
})(window);
