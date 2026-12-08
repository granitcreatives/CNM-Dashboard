<?php
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmAuthLang   = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en';
$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$cnmRegIntent  = isset($_POST['intent'])
    ? sanitize_key((string) $_POST['intent'])
    : (isset($_GET['intent']) ? sanitize_key((string) $_GET['intent']) : '');
$isTrialIntent = ($cnmRegIntent === 'trial');
?>
<?php
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome');
?>
<a href="#main-content" class="cnm-skip-link"><?php echo esc_html(cnm_t('Skip to main content', $cnmAuthLang)); ?></a>
<main id="main-content" class="cnm-auth-stage" tabindex="-1">
    <div class="cnm-auth-shell">
        <div class="cnm-card cnm-glass-card cnm-auth-card cnm-u-w-full cnm-max-w-sm cnm-p-10 cnm-radius-lg">
            <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
                <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                    <?php echo cnm_render_lang_toggle_html($cnmAuthLang, 'auth'); ?>
                </div>
            <?php endif; ?>
            <div class="cnm-u-text-center cnm-u-mb-6">
                <?php if ($isTrialIntent): ?>
                    <div id="cnmRegTrialBadge" class="cnm-auth-trial-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                        <span><?php echo esc_html(cnm_t('7-Day Free Trial Ready After Setup · ₹0 Today', $cnmAuthLang)); ?></span>
                    </div>
                <?php endif; ?>
                <h1 class="cnm-title-page cnm-text-gradient cnm-fs-4xl cnm-u-mb-2"><?php echo esc_html(cnm_t('Create Student Account', $cnmAuthLang)); ?></h1>
                <p class="cnm-text-body cnm-text-secondary"><?php echo esc_html(cnm_t('Join CNM Student Portal to organize and track your prep', $cnmAuthLang)); ?></p>
            </div>

            <?php if (!empty($error)): ?>
                <div role="alert" aria-live="assertive" class="cnm-bg-error-soft cnm-border-error cnm-text-error cnm-p-3 cnm-radius-ctrl cnm-fs-base cnm-u-mb-5">
                    <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>

            <form id="reg-form" method="POST" action="<?php echo esc_url(home_url('/register')); ?>" onsubmit="return validateRegisterForm(this);" novalidate class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
                <?php wp_nonce_field('cnm_register_action', 'cnm_register_nonce'); ?>
                <input type="hidden" name="role" id="role-field" value="student">
                <input type="hidden" name="intent" id="reg-intent" value="<?php echo esc_attr($cnmRegIntent); ?>">
                <input type="hidden" name="_cnm_legal_form_present" value="1">

                <div>
                    <label for="reg-name" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Full Name', $cnmAuthLang)); ?></label>
                    <input type="text" name="name" id="reg-name" autocomplete="name" class="cnm-input cnm-u-w-full" placeholder="e.g. Rahul Sharma" required>
                    <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-name" role="alert" aria-live="assertive"></div>
                </div>

                <div>
                    <label for="reg-email" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Email Address', $cnmAuthLang)); ?></label>
                    <input type="email" name="email" id="reg-email" autocomplete="email" class="cnm-input cnm-u-w-full" placeholder="e.g. rahul@domain.com" required>
                    <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-email" role="alert" aria-live="assertive"></div>
                </div>

                <div>
                    <label for="reg-mobile" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Mobile Number', $cnmAuthLang)); ?></label>
                    <input type="tel" name="mobile" id="reg-mobile" autocomplete="tel" class="cnm-input cnm-u-w-full" placeholder="e.g. 98201 45678" required maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                    <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-mobile" role="alert" aria-live="assertive"></div>
                </div>

                <div>
                    <label for="reg-pwd" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Password', $cnmAuthLang)); ?></label>
                    <div class="cnm-auth-pwd-wrap">
                        <input type="password" name="password" id="reg-pwd" autocomplete="new-password" aria-describedby="cnmRegPwdStrength" class="cnm-input cnm-auth-pwd-input" placeholder="<?php echo esc_attr(cnm_t('Create secure password', $cnmAuthLang)); ?>" required>
                        <button type="button" class="cnm-auth-pwd-toggle" onclick="togglePasswordVisibility('reg-pwd', this)" aria-pressed="false" aria-label="<?php echo esc_attr(cnm_t('Show password', $cnmAuthLang)); ?>" title="<?php echo esc_attr(cnm_t('Show or hide password', $cnmAuthLang)); ?>">
                            <svg class="eye-icon-open cnm-u-block" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg class="eye-icon-closed cnm-u-hidden" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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
                        <span class="cnm-reg-pwd-label" id="cnmRegPwdStrengthLabel"><?php echo esc_html(cnm_t('Min 8 characters — mix uppercase, numbers & symbols', $cnmAuthLang)); ?></span>
                    </div>
                    <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-pwd" role="alert" aria-live="assertive"></div>
                </div>

                <!-- Student Metadata fields -->
                <div id="student-only-fields" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
                    <div class="cnm-reg-two-col">
                        <div>
                            <label for="reg-class" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Class prep', $cnmAuthLang)); ?></label>
                            <select name="class" id="reg-class" class="cnm-input cnm-u-w-full">
                                <option value="11"><?php echo esc_html(cnm_t('Class 11', $cnmAuthLang)); ?></option>
                                <option value="12" selected><?php echo esc_html(cnm_t('Class 12', $cnmAuthLang)); ?></option>
                                <option value="Dropper"><?php echo esc_html(cnm_t('Dropper', $cnmAuthLang)); ?></option>
                            </select>
                        </div>
                        <div>
                            <label for="reg-target-exam" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Target Exam', $cnmAuthLang)); ?></label>
                            <select name="target_exam" id="reg-target-exam" class="cnm-input cnm-u-w-full">
                                <option value="JEE" selected>JEE</option>
                                <option value="NEET">NEET</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="reg-target-year" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Target Exam Year', $cnmAuthLang)); ?></label>
                        <input type="number" name="target_year" id="reg-target-year" class="cnm-input cnm-u-w-full" value="<?php echo (int) date('Y') + 1; ?>">
                    </div>

                    <div>
                        <label for="reg-dob" class="cnm-label-small cnm-u-block cnm-u-mb-2"><?php echo esc_html(cnm_t('Date of Birth', $cnmAuthLang)); ?> <span class="cnm-fw-normal cnm-text-secondary">(<?php echo esc_html(cnm_t('India DPDP Act 2023 age check', $cnmAuthLang)); ?>)</span></label>
                        <input type="date" name="dob" id="reg-dob" autocomplete="bday" class="cnm-input cnm-u-w-full" max="<?php echo esc_attr(gmdate('Y-m-d')); ?>">
                        <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-dob" role="alert" aria-live="assertive"></div>
                    </div>

                    <div id="cnm-guardian-fields" class="cnm-u-hidden cnm-pad-card-sm cnm-radius-md cnm-border-gold cnm-bg-gold-tint cnm-u-flex-col cnm-gap-3">
                        <div class="cnm-fs-sm cnm-leading-normal cnm-text-primary">
                            <strong class="cnm-text-gold"><?php echo esc_html(cnm_t('Under-18 Parental Consent Notice (DPDP Act 2023):', $cnmAuthLang)); ?></strong>
                            <?php echo esc_html(cnm_t('Because you are under 18, we will email a 72-hour verifiable consent link to your Parent or Lawful Guardian.', $cnmAuthLang)); ?>
                        </div>
                        <div>
                            <label for="reg-guardian-name" class="cnm-label-small cnm-u-block cnm-mb-2"><?php echo esc_html(cnm_t('Parent / Guardian Full Name', $cnmAuthLang)); ?></label>
                            <input type="text" name="guardian_name" id="reg-guardian-name" class="cnm-input cnm-u-w-full" placeholder="e.g. Rajesh Sharma">
                            <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-guardian-name" role="alert" aria-live="assertive"></div>
                        </div>
                        <div>
                            <label for="reg-guardian-email" class="cnm-label-small cnm-u-block cnm-mb-2"><?php echo esc_html(cnm_t('Parent / Guardian Email Address', $cnmAuthLang)); ?></label>
                            <input type="email" name="guardian_email" id="reg-guardian-email" class="cnm-input cnm-u-w-full" placeholder="e.g. parent@domain.com">
                            <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-guardian-email" role="alert" aria-live="assertive"></div>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="reg-accept-legal" class="cnm-u-flex cnm-u-items-start cnm-gap-2 cnm-fs-md cnm-leading-normal cnm-text-secondary cnm-u-cursor-pointer">
                        <input type="checkbox" name="accept_legal" id="reg-accept-legal" value="1" required class="cnm-mt-1 cnm-w-icon-sm cnm-h-icon-sm cnm-u-shrink-0">
                        <span>
                            <?php echo esc_html(cnm_t('I agree to the', $cnmAuthLang)); ?>
                            <a href="<?php echo esc_url(home_url('/terms')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold cnm-u-font-semi"><?php echo esc_html(cnm_t('Terms of Service', $cnmAuthLang)); ?></a>,
                            <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold cnm-u-font-semi"><?php echo esc_html(cnm_t('Privacy Policy (DPDP Act 2023)', $cnmAuthLang)); ?></a>, <?php echo esc_html(cnm_t('and', $cnmAuthLang)); ?>
                            <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold cnm-u-font-semi"><?php echo esc_html(cnm_t('Refund Policy', $cnmAuthLang)); ?></a>.
                        </span>
                    </label>
                    <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-reg-legal" role="alert" aria-live="assertive"></div>
                </div>

                <button type="submit" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-h-avatar cnm-fs-body cnm-u-mt-2"><?php echo esc_html(cnm_t('Create Account', $cnmAuthLang)); ?></button>
            </form>

            <div class="cnm-u-text-center cnm-mt-6 cnm-border-t cnm-pt-6">
                <p class="cnm-text-body cnm-fs-base"><?php echo esc_html(cnm_t('Already have an account?', $cnmAuthLang)); ?> <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-auth-link-hit cnm-text-gold cnm-no-underline cnm-u-font-semi"><?php echo esc_html(cnm_t('Sign In', $cnmAuthLang)); ?></a></p>
            </div>
        </div>

        <?php
        $panelMode = 'register';
        include __DIR__ . '/partials/auth-architecture-panel.php';
        ?>
    </div>
</main>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
