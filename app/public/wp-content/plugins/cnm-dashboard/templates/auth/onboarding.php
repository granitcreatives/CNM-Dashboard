<?php
/**
 * Upgraded 5-Step Student Onboarding & Day-1 Study Rhythm Setup (`/onboarding`)
 *
 * Preserves 100% of existing test anchors & JS signatures:
 * #cnmOnboardLaunchpad, #step-1..#step-5, #ind-1..#ind-5, #field-mobile,
 * #error-onboard-mobile, input[name="target_exam"], input[name="class"],
 * input[name="target_rank"], navigateStep(), updateRadioSelection(),
 * updateClassSelection(), #btn-prev, #btn-next, #btn-submit.
 */
if (!defined('ABSPATH')) {
    exit;
}

$cnmPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmZenCssPath = dirname(__DIR__, 2) . '/assets/css/refocus-zen.css';
$cnmZenCssVer  = file_exists($cnmZenCssPath) ? (string) filemtime($cnmZenCssPath) : '1.0.0';
$cnmI18nVer    = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';

$obExam       = in_array(strtoupper((string) ($selectedExam ?? 'JEE')), ['JEE', 'NEET'], true) ? strtoupper((string) ($selectedExam ?? 'JEE')) : 'JEE';
$obClass      = in_array((string) ($selectedClass ?? '12'), ['11', '12', 'Dropper'], true) ? (string) ($selectedClass ?? '12') : '12';
$obYear       = (int) ($selectedYear ?? ((int) date('Y') + 1));
$obRank       = max(1, (int) ($selectedRank ?? 1000));
$obLocked     = !empty($isAdmissionLocked);
$obReview     = !empty($isReviewMode);
$obNickname   = (string) ($studentNickname ?? '');
$obPrefs      = is_array($studentPrefs ?? null) ? $studentPrefs : [];
$obLang       = ($obPrefs['appearance']['lang'] ?? (function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang(0) : 'en')) === 'hi' ? 'hi' : 'en';
$obTheme      = ($obPrefs['appearance']['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$obDashMode   = ($obPrefs['appearance']['dashboard_mode'] ?? 'simple') === 'gamified' ? 'gamified' : 'simple';
$obDream      = (string) ($obPrefs['dream_college'] ?? ($obExam === 'NEET' ? 'AIIMS New Delhi' : 'IIT Bombay'));
$obDailyHrs   = in_array((int) ($obPrefs['daily_study_hours'] ?? 4), [2, 4, 6, 8], true) ? (int) ($obPrefs['daily_study_hours'] ?? 4) : 4;
$obMvdHrs     = (float) ($obPrefs['mvd_hours'] ?? 1.5);
$obSprintMins = in_array((int) ($obPrefs['study_rhythm']['default_focus_minutes'] ?? 25), [25, 50, 90], true) ? (int) ($obPrefs['study_rhythm']['default_focus_minutes'] ?? 25) : 25;
$obPeakWindow = in_array((string) ($obPrefs['peak_energy_window'] ?? 'morning'), ['morning', 'afternoon', 'evening'], true) ? (string) ($obPrefs['peak_energy_window'] ?? 'morning') : 'morning';
$rawObProgs   = is_array($enrolledPrograms ?? null) ? $enrolledPrograms : [];
$obPrograms   = [];
foreach ($rawObProgs as $rp) {
    if (is_array($rp)) {
        if (!empty($rp['is_active']) && !empty($rp['name'])) {
            $obPrograms[] = (string) $rp['name'];
        }
    } elseif (is_string($rp) && $rp !== '') {
        $obPrograms[] = $rp;
    }
}
$obDreamPresetsJee  = ['IIT Bombay', 'IIT Delhi', 'IIT Madras', 'NIT Trichy'];
$obDreamPresetsNeet = ['AIIMS New Delhi', 'JIPMER Puducherry', 'AFMC Pune', 'MAMC New Delhi'];
$obInitialDreamChips = ($obExam === 'NEET') ? $obDreamPresetsNeet : $obDreamPresetsJee;
?>
<?php
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
?>
<style>
.cnm-sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
.cnm-sr-only:focus-visible + .cnm-card,
.cnm-sr-only:focus-visible + .cnm-ob-choice-card {
    outline: 2px solid var(--primary-gold, #F2B84B);
    outline-offset: 3px;
    box-shadow: 0 0 15px rgba(242, 184, 75, 0.4);
}
.cnm-ob-chip-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 8px;
}
.cnm-ob-chip {
    min-height: 44px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid var(--border-color, #2B3B52);
    background: rgba(255, 255, 255, 0.03);
    color: var(--text-secondary, #BBC7D8);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}
.cnm-ob-chip:hover,
.cnm-ob-chip.is-active {
    border-color: var(--primary-gold, #F2B84B);
    color: var(--primary-gold, #F2B84B);
    background: rgba(242, 184, 75, 0.12);
}
.cnm-ob-choice-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
}
.cnm-ob-choice-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    min-height: 54px;
    padding: 12px 14px;
    border-radius: 12px;
    border: 2px solid var(--border-color, #2B3B52);
    background: rgba(255, 255, 255, 0.02);
    color: var(--text-primary, #F4F7FC);
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    text-align: center;
    transition: all 0.2s ease;
}
.cnm-ob-choice-card.is-selected {
    border-color: var(--primary-gold, #F2B84B);
    background: rgba(242, 184, 75, 0.12);
    color: var(--primary-gold, #F2B84B);
}
.cnm-ob-lock-notice {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 10px;
    background: rgba(56, 189, 248, 0.12);
    border: 1px solid rgba(56, 189, 248, 0.35);
    color: #38BDF8;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 16px;
}
.cnm-ob-locked-card {
    opacity: 0.45;
    pointer-events: none;
}
.cnm-ob-summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 12px;
    margin-bottom: 20px;
}
.cnm-ob-summary-box {
    padding: 12px 14px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid var(--border-color, #2B3B52);
}
.cnm-ob-summary-label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary, #9FB0C7);
    margin-bottom: 4px;
}
.cnm-ob-summary-val {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--text-primary, #F4F7FC);
}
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
</style>

<a href="#main-content" class="cnm-skip-link">Skip to main content</a>
<main id="main-content" class="cnm-auth-stage" tabindex="-1">
    <div class="cnm-card cnm-glass-card cnm-onboard-card cnm-u-w-full cnm-u-x21cbd2 cnm-u-xdab274 cnm-u-x96e646" id="cnmOnboardLaunchpad">
        <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
            <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                <?php echo cnm_render_lang_toggle_html($obLang, 'onboarding'); ?>
            </div>
        <?php endif; ?>

        <!-- Onboarding Header -->
        <div class="cnm-onboard-launchpad-hdr">
            <span class="cnm-auth-eyebrow" id="cnmOnboardStepBadge">Student Setup · Step 1 of 5 · Profile &amp; Comfort</span>
            <h1 class="cnm-title-page cnm-text-gradient cnm-u-x3ddade cnm-u-m-0">
                <?php echo $obReview ? 'Update Your Day-1 Study Rhythm' : 'Set Up Your Study Workspace'; ?>
            </h1>
            <p class="cnm-text-body cnm-u-x648508 cnm-u-m-0 cnm-u-x7da948">
                Personalize your language, exam focus, target rank, and daily study pace in five quick steps.
            </p>
        </div>

        <!-- Progress Steps Indicator -->
        <div class="cnm-onboard-stepper-box">
            <div class="cnm-onboard-stepper-track">
                <div class="cnm-u-x9eb582 cnm-u-xe4f137 cnm-u-x818d7f cnm-u-x938eab cnm-u-x1c75ff cnm-u-x78a854 cnm-u-x22dc37"></div>
                <div id="progress-line" class="cnm-u-x9eb582 cnm-u-xe4f137 cnm-u-x818d7f cnm-u-xa8a534 cnm-u-x1c75ff cnm-u-x25d848 cnm-u-xb58325 cnm-u-x2f0c0e"></div>

                <div class="step-indicator active-step cnm-onboard-step-node cnm-u-x50666a cnm-u-x392b51" id="ind-1">
                    <div class="step-dot cnm-u-x3666be cnm-u-xfbc1ae cnm-u-x30e897 cnm-u-x25d848 cnm-u-x0f094d cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594 cnm-u-font-bold">1</div>
                    <span class="cnm-label-small cnm-onboard-step-label cnm-u-x38ae72">Profile</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-u-x50666a cnm-u-x392b51" id="ind-2">
                    <div class="step-dot cnm-u-x3666be cnm-u-xfbc1ae cnm-u-x30e897 cnm-u-xcda241 cnm-u-xbbd2b8 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594 cnm-u-font-bold cnm-u-x87cb09">2</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Exam</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-u-x50666a cnm-u-x392b51" id="ind-3">
                    <div class="step-dot cnm-u-x3666be cnm-u-xfbc1ae cnm-u-x30e897 cnm-u-xcda241 cnm-u-xbbd2b8 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594 cnm-u-font-bold cnm-u-x87cb09">3</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Class</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-u-x50666a cnm-u-x392b51" id="ind-4">
                    <div class="step-dot cnm-u-x3666be cnm-u-xfbc1ae cnm-u-x30e897 cnm-u-xcda241 cnm-u-xbbd2b8 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594 cnm-u-font-bold cnm-u-x87cb09">4</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Goal</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-u-x50666a cnm-u-x392b51" id="ind-5">
                    <div class="step-dot cnm-u-x3666be cnm-u-xfbc1ae cnm-u-x30e897 cnm-u-xcda241 cnm-u-xbbd2b8 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594 cnm-u-font-bold cnm-u-x87cb09">5</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Ready</span>
                </div>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <div role="alert" aria-live="assertive" class="cnm-u-xf77bdb cnm-u-xeaf0d2 cnm-u-x1f6293 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xdf6710 cnm-u-mb-5">
                <?php echo esc_html((string) $error); ?>
            </div>
        <?php endif; ?>

        <!-- Onboarding Form -->
        <form method="POST" action="<?php echo esc_url(home_url('/onboarding')); ?>">
            <?php wp_nonce_field('cnm_onboarding_action', 'cnm_onboarding_nonce'); ?>
            <?php if ($obReview): ?>
                <input type="hidden" name="is_review_mode" value="1">
            <?php endif; ?>

            <!-- STEP 1: Profile & Comfort -->
            <div class="onboard-step cnm-u-block" id="step-1">
                <h2 class="cnm-title-section cnm-text-gradient cnm-u-mb-4">Profile &amp; Workspace Comfort</h2>
                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                    <div class="cnm-u-grid cnm-u-x9cad46 cnm-u-x1e4e71">
                        <div>
                            <label for="field-fullname" class="cnm-label-small cnm-u-block cnm-u-x4feedf">Full Name</label>
                            <input type="text" id="field-fullname" autocomplete="name" class="cnm-input cnm-u-w-full cnm-u-x4bb066 cnm-u-xeba8ef" value="<?php echo esc_attr((string) ($studentName ?? '')); ?>" disabled>
                        </div>
                        <div>
                            <label for="field-email" class="cnm-label-small cnm-u-block cnm-u-x4feedf">Email Address</label>
                            <input type="email" id="field-email" autocomplete="email" class="cnm-input cnm-u-w-full cnm-u-x4bb066 cnm-u-xeba8ef" value="<?php echo esc_attr((string) ($studentEmail ?? '')); ?>" disabled>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-u-x9cad46 cnm-u-x1e4e71">
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-nickname">Preferred Nickname (Optional)</label>
                            <input type="text" name="nickname" id="field-nickname" autocomplete="nickname" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr($obNickname); ?>" placeholder="What should we call you?" maxlength="40">
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-mobile">Mobile / WhatsApp Number</label>
                            <input type="tel" name="mobile" id="field-mobile" autocomplete="tel" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr((string) ($studentMobile ?? '')); ?>" placeholder="e.g. 98201 45678" required maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                            <div class="cnm-inline-error cnm-u-x1f6293 cnm-u-x7a4594 cnm-u-mt-1 cnm-u-hidden" id="error-onboard-mobile" role="alert" aria-live="assertive"></div>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-u-x9cad46 cnm-u-gap-4">
                        <div>
                            <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Dashboard Language</span>
                            <div class="cnm-ob-choice-grid" data-no-i18n="1">
                                <label class="cnm-u-x8410c9">
                                    <input type="radio" name="ui_lang" value="en" <?php checked($obLang, 'en'); ?> class="cnm-sr-only" onchange="cnmObSetLang('en')">
                                    <span class="cnm-ob-choice-card<?php echo $obLang === 'en' ? ' is-selected' : ''; ?>" id="card-lang-en">English</span>
                                </label>
                                <label class="cnm-u-x8410c9">
                                    <input type="radio" name="ui_lang" value="hi" <?php checked($obLang, 'hi'); ?> class="cnm-sr-only" onchange="cnmObSetLang('hi')">
                                    <span class="cnm-ob-choice-card<?php echo $obLang === 'hi' ? ' is-selected' : ''; ?>" id="card-lang-hi">हिंदी</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Color Theme</span>
                            <div class="cnm-ob-choice-grid">
                                <label class="cnm-u-x8410c9">
                                    <input type="radio" name="theme" value="dark" <?php checked($obTheme, 'dark'); ?> class="cnm-sr-only" onchange="cnmObSetTheme('dark')">
                                    <span class="cnm-ob-choice-card<?php echo $obTheme === 'dark' ? ' is-selected' : ''; ?>" id="card-theme-dark">Dark Navy</span>
                                </label>
                                <label class="cnm-u-x8410c9">
                                    <input type="radio" name="theme" value="light" <?php checked($obTheme, 'light'); ?> class="cnm-sr-only" onchange="cnmObSetTheme('light')">
                                    <span class="cnm-ob-choice-card<?php echo $obTheme === 'light' ? ' is-selected' : ''; ?>" id="card-theme-light">Daylight Light</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Choose Your Dashboard Style (Switch Anytime in 1 Click)</span>
                        <div class="cnm-ob-choice-grid cnm-u-x9cad46">
                            <label class="cnm-u-x8410c9">
                                <input type="radio" name="dashboard_mode" value="simple" <?php checked($obDashMode, 'simple'); ?> class="cnm-sr-only" onchange="document.getElementById('card-mode-simple').classList.add('is-selected');document.getElementById('card-mode-gamified').classList.remove('is-selected');">
                                <span class="cnm-ob-choice-card<?php echo $obDashMode === 'simple' ? ' is-selected' : ''; ?> cnm-u-items-start cnm-u-x26cef2 cnm-u-xbb27b9" id="card-mode-simple">
                                    <span>Simple Study Desk</span>
                                    <small class="cnm-u-x7a4594 cnm-u-xaf5bb0 cnm-u-x3a45f3">Calm, everyday names (Learn, Practice, Mistake Log, Timer) with zero clutter.</small>
                                </span>
                            </label>
                            <label class="cnm-u-x8410c9">
                                <input type="radio" name="dashboard_mode" value="gamified" <?php checked($obDashMode, 'gamified'); ?> class="cnm-sr-only" onchange="document.getElementById('card-mode-gamified').classList.add('is-selected');document.getElementById('card-mode-simple').classList.remove('is-selected');">
                                <span class="cnm-ob-choice-card<?php echo $obDashMode === 'gamified' ? ' is-selected' : ''; ?> cnm-u-items-start cnm-u-x26cef2 cnm-u-xbb27b9" id="card-mode-gamified">
                                    <span>Gamified Rank Arena</span>
                                    <small class="cnm-u-x7a4594 cnm-u-xaf5bb0 cnm-u-x3a45f3">Earn XP, squash bugs in Bug Tracker, climb Weekly Leagues &amp; play focus music.</small>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Exam -->
            <div class="onboard-step cnm-u-hidden" id="step-2">
                <h2 class="cnm-title-section cnm-text-gradient cnm-u-x390758">Select Target Exam</h2>
                <p class="cnm-text-body cnm-u-xeb7e85">Your syllabus map, chapter ratings, and mock tests align directly with your target exam.</p>
                <?php if ($obLocked): ?>
                    <div class="cnm-ob-lock-notice">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Admission Verified — your enrolled exam stream is locked to protect your syllabus progress.</span>
                    </div>
                <?php endif; ?>
                <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-x37e68c">
                    <label class="<?php echo ($obLocked && $obExam !== 'JEE') ? 'cnm-ob-locked-card cnm-u-cursor-disabled' : 'cnm-u-cursor-pointer'; ?>">
                        <input type="radio" name="target_exam" value="JEE" <?php checked($obExam, 'JEE'); ?> class="cnm-sr-only" onchange="updateRadioSelection('JEE')">
                        <div id="card-exam-JEE" class="cnm-card cnm-glass-card cnm-ob-select-card<?php echo $obExam === 'JEE' ? ' is-selected' : ''; ?>">
                            <h3 class="cnm-u-x4ef9d2 cnm-u-font-bold cnm-u-x29dc4c cnm-u-x4feedf">JEE</h3>
                            <span class="cnm-label-small">Engineering Track</span>
                        </div>
                    </label>
                    <label class="<?php echo ($obLocked && $obExam !== 'NEET') ? 'cnm-ob-locked-card cnm-u-cursor-disabled' : 'cnm-u-cursor-pointer'; ?>">
                        <input type="radio" name="target_exam" value="NEET" <?php checked($obExam, 'NEET'); ?> class="cnm-sr-only" onchange="updateRadioSelection('NEET')">
                        <div id="card-exam-NEET" class="cnm-card cnm-glass-card cnm-ob-select-card<?php echo $obExam === 'NEET' ? ' is-selected' : ''; ?>">
                            <h3 class="cnm-u-x4ef9d2 cnm-u-font-bold cnm-u-x29dc4c cnm-u-x4feedf">NEET</h3>
                            <span class="cnm-label-small">Medical Track</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- STEP 3: Class & Year -->
            <div class="onboard-step cnm-u-hidden" id="step-3">
                <h2 class="cnm-title-section cnm-text-gradient cnm-u-x390758">Select Current Class &amp; Target Year</h2>
                <p class="cnm-text-body cnm-u-xeb7e85">Choose the class stage and exam year that match your preparation timeline.</p>
                <?php if ($obLocked): ?>
                    <div class="cnm-ob-lock-notice">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Admission Verified — class and exam year are locked to your enrolled batch.</span>
                    </div>
                <?php endif; ?>
                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-xeb7e85">
                    <?php
                    $classOpts = [
                        '11'      => ['Class 11 Prep', '2-Year Syllabus Timeline'],
                        '12'      => ['Class 12 Prep', '1-Year Syllabus Timeline'],
                        'Dropper' => ['Dropper Preparation', 'Focused Repeater Track'],
                    ];
                    foreach ($classOpts as $cVal => $cMeta):
                        $isSel = ($obClass === $cVal);
                        $isLockedOut = ($obLocked && !$isSel);
                    ?>
                        <label class="<?php echo $isLockedOut ? 'cnm-ob-locked-card cnm-u-cursor-disabled' : 'cnm-u-cursor-pointer'; ?>">
                            <input type="radio" name="class" value="<?php echo esc_attr($cVal); ?>" <?php checked($obClass, $cVal); ?> class="cnm-sr-only" onchange="updateClassSelection('<?php echo esc_js($cVal); ?>')">
                            <div id="card-class-<?php echo esc_attr($cVal); ?>" class="cnm-card cnm-glass-card cnm-ob-select-card cnm-ob-select-card--row<?php echo $isSel ? ' is-selected' : ''; ?>">
                                <span class="cnm-text-body cnm-u-font-bold"><?php echo esc_html($cMeta[0]); ?></span>
                                <span class="cnm-label-small"><?php echo esc_html($cMeta[1]); ?></span>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-target-year">Target Exam Year</label>
                    <input type="number" name="target_year" id="field-target-year" class="cnm-input cnm-u-w-full cnm-u-xb746ef" value="<?php echo (int) $obYear; ?>" min="2026" max="2032" <?php echo $obLocked ? 'readonly' : ''; ?>>
                </div>
            </div>

            <!-- STEP 4: Goal & Study Rhythm -->
            <div class="onboard-step cnm-u-hidden" id="step-4">
                <h2 class="cnm-title-section cnm-text-gradient cnm-u-x390758">Goal &amp; Daily Study Rhythm</h2>
                <p class="cnm-text-body cnm-u-xeb7e85">Set your target rank, dream institute, and a realistic daily study rhythm.</p>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-x37e68c">
                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-target-rank">Target AIR (All India Rank)</label>
                        <input type="number" name="target_rank" id="field-target-rank" class="cnm-input cnm-u-w-full cnm-u-x253abc cnm-u-font-bold cnm-u-x38ae72 cnm-u-x801160 cnm-u-text-center" value="<?php echo (int) $obRank; ?>" min="1" max="100000">
                        <div class="cnm-ob-chip-row" aria-label="Quick Target Rank Presets">
                            <?php foreach ([100, 500, 1000, 5000] as $rPreset): ?>
                                <button type="button" class="cnm-ob-chip" onclick="cnmObPickRank(<?php echo (int) $rPreset; ?>)">AIR &le; <?php echo (int) $rPreset; ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-dream-college">Dream Institute</label>
                        <input type="text" name="dream_college" id="field-dream-college" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr($obDream); ?>" maxlength="80" placeholder="<?php echo esc_attr($obExam === 'NEET' ? 'e.g. AIIMS New Delhi' : 'e.g. IIT Bombay'); ?>">
                        <div class="cnm-ob-chip-row" id="cnmObDreamChips" aria-label="Quick Dream Institute Presets">
                            <?php foreach ($obInitialDreamChips as $inst): ?>
                                <button type="button" class="cnm-ob-chip" onclick="cnmObPickDream('<?php echo esc_js($inst); ?>')"><?php echo esc_html($inst); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-u-x9cad46 cnm-u-x1e4e71">
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-daily-hours">Daily Study Hours</label>
                            <select name="daily_study_hours" id="field-daily-hours" class="cnm-input cnm-u-w-full">
                                <?php foreach ([2, 4, 6, 8] as $dh): ?>
                                    <option value="<?php echo (int) $dh; ?>" <?php selected($obDailyHrs, $dh); ?>><?php echo (int) $dh; ?> hours / day</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-mvd-hours">Light-Day Floor</label>
                            <select name="mvd_hours" id="field-mvd-hours" class="cnm-input cnm-u-w-full">
                                <?php foreach ([1, 1.5, 2] as $mh): ?>
                                    <option value="<?php echo esc_attr((string) $mh); ?>" <?php selected((string) $obMvdHrs, (string) $mh); ?>><?php echo esc_html((string) $mh); ?> hours on low-energy days</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-sprint-mins">Focus Sprint Length</label>
                            <select name="focus_sprint_minutes" id="field-sprint-mins" class="cnm-input cnm-u-w-full">
                                <?php foreach ([25, 50, 90] as $sm): ?>
                                    <option value="<?php echo (int) $sm; ?>" <?php selected($obSprintMins, $sm); ?>><?php echo (int) $sm; ?> minutes</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-u-x4feedf" for="field-peak-window">Peak Energy Window</label>
                            <select name="peak_energy_window" id="field-peak-window" class="cnm-input cnm-u-w-full">
                                <option value="morning" <?php selected($obPeakWindow, 'morning'); ?>>Morning</option>
                                <option value="afternoon" <?php selected($obPeakWindow, 'afternoon'); ?>>Afternoon</option>
                                <option value="evening" <?php selected($obPeakWindow, 'evening'); ?>>Evening</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 5: Ready -->
            <div class="onboard-step cnm-u-hidden" id="step-5">
                <h2 class="cnm-title-section cnm-text-gradient cnm-u-mb-3">Your Study Plan Is Ready</h2>
                <p class="cnm-text-body cnm-u-xeb7e85">Review your setup below and choose where you want to start first.</p>

                <div class="cnm-ob-summary-grid" id="cnmObSummaryGrid">
                    <div class="cnm-ob-summary-box">
                        <span class="cnm-ob-summary-label">Target Exam</span>
                        <span class="cnm-ob-summary-val" id="cnmObSumExam"><?php echo esc_html($obExam . ' ' . $obYear); ?></span>
                    </div>
                    <div class="cnm-ob-summary-box">
                        <span class="cnm-ob-summary-label">Class Stage</span>
                        <span class="cnm-ob-summary-val" id="cnmObSumClass"><?php echo esc_html($obClass); ?></span>
                    </div>
                    <div class="cnm-ob-summary-box">
                        <span class="cnm-ob-summary-label">Target AIR</span>
                        <span class="cnm-ob-summary-val" id="cnmObSumRank">AIR &le; <?php echo (int) $obRank; ?></span>
                    </div>
                    <div class="cnm-ob-summary-box">
                        <span class="cnm-ob-summary-label">Daily Rhythm</span>
                        <span class="cnm-ob-summary-val" id="cnmObSumRhythm"><?php echo esc_html($obDailyHrs . 'h/day · ' . $obSprintMins . 'm sprint'); ?></span>
                    </div>
                </div>

                <div class="cnm-u-xae39ed cnm-u-xf9fa07 cnm-u-x87cb09 cnm-u-x1f92f6 cnm-u-xeb7e85 cnm-u-flex cnm-u-items-center cnm-u-x1e4e71">
                    <span aria-hidden="true" class="cnm-u-xd230d1 cnm-u-xb62d66 cnm-u-x420aab cnm-u-x4e575d cnm-u-x7354dd cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-xc2bafe">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    </span>
                    <div>
                        <?php if (!empty($obPrograms)): ?>
                            <strong class="cnm-u-block cnm-u-xdf6710 cnm-u-x29dc4c">Enrolled 5R Programs</strong>
                            <small class="cnm-u-x0f6b1e"><?php echo esc_html(implode(' · ', $obPrograms)); ?></small>
                        <?php else: ?>
                            <strong class="cnm-u-block cnm-u-xdf6710 cnm-u-x29dc4c">Current Plan Status</strong>
                            <small class="cnm-u-x0f6b1e">Free Tier — Ready for 7-Day All-5R Free Trial</small>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Where would you like to start?</span>
                    <div class="cnm-ob-choice-grid">
                        <label class="cnm-u-x8410c9">
                            <input type="radio" name="launch_destination" value="today" checked class="cnm-sr-only" onchange="cnmObSetDest('today')">
                            <span class="cnm-ob-choice-card is-selected" id="card-dest-today">Today's Plan</span>
                        </label>
                        <label class="cnm-u-x8410c9">
                            <input type="radio" name="launch_destination" value="reconnect" class="cnm-sr-only" onchange="cnmObSetDest('reconnect')">
                            <span class="cnm-ob-choice-card" id="card-dest-reconnect">First Concept Lesson</span>
                        </label>
                        <label class="cnm-u-x8410c9">
                            <input type="radio" name="launch_destination" value="rank_snapshot" class="cnm-sr-only" onchange="cnmObSetDest('rank_snapshot')">
                            <span class="cnm-ob-choice-card" id="card-dest-rank_snapshot">Rank Snapshot</span>
                        </label>
                    </div>
                </div>

                <input type="hidden" name="activate_free_trial" id="field-activate-trial" value="0">
                <?php
                $obTrialState = is_array($trialStatus ?? null) ? (string) ($trialStatus['state'] ?? 'eligible') : (function_exists('cnm_get_student_trial_status') ? (string) (cnm_get_student_trial_status(0)['state'] ?? 'eligible') : 'eligible');
                if ($obTrialState === '' || $obTrialState === 'eligible'): ?>
                    <div id="cnmObTrialCard" class="cnm-u-xfb3bd8 cnm-u-x72286c cnm-u-xf9fa07 cnm-u-xe35ed5 cnm-u-x197b81 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-x1e4e71 cnm-u-flex-wrap">
                        <div class="cnm-u-x59b290">
                            <strong class="cnm-u-block cnm-u-x22baad cnm-u-x7354dd cnm-u-mb-1">7-Day Free Trial Available</strong>
                            <small class="cnm-u-block cnm-u-xd7b3d2 cnm-u-x4feedf">Explore starter tools across all 5 programs for 7 days — no payment required today.</small>
                            <small class="cnm-u-block cnm-u-xb4f99a cnm-u-font-semi">&#10003; &#8377;0 today &middot; &#10003; No auto-debit &middot; &#10003; 100% progress saved forever</small>
                        </div>
                        <button type="submit" id="btn-submit-trial" class="cnm-btn cnm-btn-primary cnm-u-x745708 cnm-u-x3c4a19" onclick="var f=document.getElementById('field-activate-trial'); if(f) f.value='1';">
                            Start 7-Day Free Trial &amp; Launch &rarr;
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer Navigation -->
            <div class="cnm-onboard-actions cnm-u-flex cnm-u-justify-between cnm-u-gap-3 cnm-u-x882a3e cnm-u-x8322aa cnm-u-x59caaa">
                <button type="button" id="btn-prev" class="cnm-btn cnm-btn-secondary cnm-u-x8a4619 cnm-u-x745708 cnm-u-x5842dd" onclick="navigateStep(-1)">Back</button>
                <button type="button" id="btn-next" class="cnm-btn cnm-btn-primary cnm-u-x745708 cnm-u-xfa4dc4" onclick="navigateStep(1)">Next Step</button>
                <button type="submit" id="btn-submit" class="cnm-btn cnm-btn-primary cnm-u-hidden cnm-u-x745708 cnm-u-xa4111f cnm-u-xcd6a23 cnm-u-x0d755c cnm-u-x0ca1df">
                    <?php echo $obReview ? 'Save & Return' : 'Complete Setup'; ?>
                </button>
            </div>
        </form>
    </div>
</main>

<script>
let currentStep = 1;
const totalSteps = 5;

function cnmObSetLang(lang) {
    ['en', 'hi'].forEach(function(l) {
        var card = document.getElementById('card-lang-' + l);
        if (card) card.classList.toggle('is-selected', l === lang);
    });
    if (window.CNM_I18N && typeof window.CNM_I18N.setLang === 'function') {
        window.CNM_I18N.setLang(lang, { persist: true });
    }
}

function cnmObSetTheme(theme) {
    ['dark', 'light'].forEach(function(t) {
        var card = document.getElementById('card-theme-' + t);
        if (card) card.classList.toggle('is-selected', t === theme);
    });
    if (document.documentElement) {
        document.documentElement.setAttribute('data-cnm-theme', theme);
    }
}

function cnmObPickRank(rank) {
    var el = document.getElementById('field-target-rank');
    if (el) el.value = String(rank);
}

function cnmObPickDream(name) {
    var el = document.getElementById('field-dream-college');
    if (el) el.value = name;
}

function cnmObSetDest(dest) {
    ['today', 'reconnect', 'rank_snapshot'].forEach(function(d) {
        var card = document.getElementById('card-dest-' + d);
        if (card) card.classList.toggle('is-selected', d === dest);
    });
}

function refreshOnboardingSummary() {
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
}

function navigateStep(direction) {
    if (direction === 1 && currentStep === 1) {
        const mobileField = document.getElementById('field-mobile');
        const errorEl = document.getElementById('error-onboard-mobile');
        errorEl.style.display = 'none';
        errorEl.textContent = '';
        mobileField.removeAttribute('aria-invalid');
        mobileField.removeAttribute('aria-describedby');

        const mobile = mobileField.value.replace(/\s+/g, '');
        const mobileRegex = /^[6-9][0-9]{9}$/;
        let mobileError = '';

        if (!mobile) {
            mobileError = 'Mobile number is required.';
        } else if (!mobileRegex.test(mobile)) {
            mobileError = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).';
        } else if (/^(.)\1{9}$/.test(mobile)) {
            mobileError = 'Obvious placeholder/test numbers are not allowed.';
        } else {
            const placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
            if (placeholders.includes(mobile)) {
                mobileError = 'Obvious placeholder/test numbers are not allowed.';
            }
        }
        if (mobileError) {
            errorEl.textContent = mobileError;
            errorEl.style.display = 'block';
            mobileField.setAttribute('aria-invalid', 'true');
            mobileField.setAttribute('aria-describedby', 'error-onboard-mobile');
            if (typeof mobileField.focus === 'function') {
                mobileField.focus();
            }
            return;
        }
    }

    document.getElementById(`step-${currentStep}`).style.display = 'none';
    currentStep += direction;
    document.getElementById(`step-${currentStep}`).style.display = 'block';
    if (currentStep === 4) {
        const chosenExamEl = document.querySelector('input[name="target_exam"]:checked');
        syncDreamInstitutePresets(chosenExamEl ? chosenExamEl.value : 'JEE');
    }

    const progressPercent = ((currentStep - 1) / (totalSteps - 1)) * 100;
    document.getElementById('progress-line').style.width = `${progressPercent}%`;

    const stepNames = ['Profile & Comfort', 'Exam', 'Class & Year', 'Goal & Study Rhythm', 'Ready'];
    const stepBadge = document.getElementById('cnmOnboardStepBadge');
    if (stepBadge) {
        stepBadge.textContent = `Student Setup · Step ${currentStep} of ${totalSteps} · ${stepNames[currentStep - 1] || 'Setup'}`;
    }

    for (let i = 1; i <= totalSteps; i++) {
        const dot = document.getElementById(`ind-${i}`).querySelector('.step-dot');
        const text = document.getElementById(`ind-${i}`).querySelector('.cnm-label-small');
        if (i < currentStep) {
            dot.style.background = 'var(--primary-emerald)';
            dot.style.borderColor = 'var(--primary-emerald)';
            dot.style.color = '#000000';
            text.style.color = 'var(--primary-emerald)';
        } else if (i === currentStep) {
            dot.style.background = 'var(--primary-gold)';
            dot.style.borderColor = 'var(--primary-gold)';
            dot.style.color = '#000000';
            text.style.color = 'var(--primary-gold)';
        } else {
            dot.style.background = '#222';
            dot.style.borderColor = 'var(--border-color)';
            dot.style.color = '#ffffff';
            text.style.color = 'var(--text-secondary)';
        }
    }

    document.getElementById('btn-prev').style.visibility = currentStep === 1 ? 'hidden' : 'visible';

    if (currentStep === totalSteps) {
        refreshOnboardingSummary();
        document.getElementById('btn-next').style.display = 'none';
        document.getElementById('btn-submit').style.display = 'block';
    } else {
        document.getElementById('btn-next').style.display = 'block';
        document.getElementById('btn-submit').style.display = 'none';
    }
}

const CNM_OB_DREAM_PRESETS = {
    JEE: ['IIT Bombay', 'IIT Delhi', 'IIT Madras', 'NIT Trichy'],
    NEET: ['AIIMS New Delhi', 'JIPMER Puducherry', 'AFMC Pune', 'MAMC New Delhi']
};

function syncDreamInstitutePresets(selectedExam) {
    const examKey = String(selectedExam || 'JEE').toUpperCase() === 'NEET' ? 'NEET' : 'JEE';
    const presets = CNM_OB_DREAM_PRESETS[examKey];
    const oppositePresets = CNM_OB_DREAM_PRESETS[examKey === 'NEET' ? 'JEE' : 'NEET'];
    const chipContainer = document.getElementById('cnmObDreamChips');
    const dreamInput = document.getElementById('field-dream-college');

    if (dreamInput) {
        dreamInput.placeholder = examKey === 'NEET' ? 'e.g. AIIMS New Delhi' : 'e.g. IIT Bombay';
        const curVal = (dreamInput.value || '').trim();
        if (!curVal || oppositePresets.indexOf(curVal) !== -1) {
            dreamInput.value = presets[0];
        }
    }

    if (chipContainer) {
        while (chipContainer.firstChild) {
            chipContainer.removeChild(chipContainer.firstChild);
        }
        presets.forEach(function(inst) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cnm-ob-chip';
            btn.textContent = inst;
            btn.addEventListener('click', function() { cnmObPickDream(inst); });
            chipContainer.appendChild(btn);
        });
    }
}

function updateRadioSelection(selectedExam) {
    const exams = ['JEE', 'NEET'];
    exams.forEach(ex => {
        const card = document.getElementById(`card-exam-${ex}`);
        if (card) card.classList.toggle('is-selected', ex === selectedExam);
    });
    syncDreamInstitutePresets(selectedExam);
}

function updateClassSelection(selectedClass) {
    const classes = ['11', '12', 'Dropper'];
    classes.forEach(c => {
        const card = document.getElementById(`card-class-${c}`);
        if (card) card.classList.toggle('is-selected', c === selectedClass);
    });
}
</script>
