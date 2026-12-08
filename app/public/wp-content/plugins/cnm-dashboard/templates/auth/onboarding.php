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
cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome');
?>

<a href="#main-content" class="cnm-skip-link">Skip to main content</a>
<main id="main-content" class="cnm-auth-stage" tabindex="-1">
    <div class="cnm-card cnm-glass-card cnm-onboard-card cnm-u-w-full cnm-max-w-md cnm-p-8 cnm-radius-lg" id="cnmOnboardLaunchpad">
        <?php if (function_exists('cnm_render_lang_toggle_html')): ?>
            <div class="cnm-auth-lang-bar cnm-auth-card-topbar">
                <?php echo cnm_render_lang_toggle_html($obLang, 'onboarding'); ?>
            </div>
        <?php endif; ?>

        <!-- Onboarding Header -->
        <div class="cnm-onboard-launchpad-hdr">
            <span class="cnm-auth-eyebrow" id="cnmOnboardStepBadge">Student Setup · Step 1 of 5 · Profile &amp; Comfort</span>
            <h1 class="cnm-title-page cnm-text-gradient cnm-fs-base cnm-u-m-0">
                <?php echo $obReview ? 'Update Your Day-1 Study Rhythm' : 'Set Up Your Study Workspace'; ?>
            </h1>
            <p class="cnm-text-body cnm-u-color-muted cnm-u-m-0 cnm-max-w-md">
                Personalize your language, exam focus, target rank, and daily study pace in five quick steps.
            </p>
        </div>

        <!-- Progress Steps Indicator -->
        <div class="cnm-onboard-stepper-box">
            <div class="cnm-onboard-stepper-track">
                <div class="cnm-absolute cnm-top-sm cnm-left-0 cnm-right-0 cnm-h-bar-xs cnm-bg-subtle cnm-z-1"></div>
                <div id="progress-line" class="cnm-absolute cnm-top-sm cnm-left-0 cnm-w-0 cnm-h-bar-xs cnm-bg-gold cnm-z-1 cnm-transition-width"></div>

                <div class="step-indicator active-step cnm-onboard-step-node cnm-relative cnm-z-1" id="ind-1">
                    <div class="step-dot cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-gold cnm-text-gold-ink cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm cnm-u-font-bold">1</div>
                    <span class="cnm-label-small cnm-onboard-step-label cnm-text-gold">Profile</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-relative cnm-z-1" id="ind-2">
                    <div class="step-dot cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-card cnm-text-white cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm cnm-u-font-bold cnm-border">2</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Exam</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-relative cnm-z-1" id="ind-3">
                    <div class="step-dot cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-card cnm-text-white cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm cnm-u-font-bold cnm-border">3</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Class</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-relative cnm-z-1" id="ind-4">
                    <div class="step-dot cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-card cnm-text-white cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm cnm-u-font-bold cnm-border">4</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Goal</span>
                </div>
                <div class="step-indicator cnm-onboard-step-node cnm-relative cnm-z-1" id="ind-5">
                    <div class="step-dot cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-card cnm-text-white cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-sm cnm-u-font-bold cnm-border">5</div>
                    <span class="cnm-label-small cnm-onboard-step-label">Ready</span>
                </div>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <div role="alert" aria-live="assertive" class="cnm-bg-error-soft cnm-border-error cnm-text-error cnm-p-3 cnm-radius-ctrl cnm-fs-base cnm-u-mb-5">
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
                    <div class="cnm-u-grid cnm-grid-auto-md cnm-gap-3">
                        <div>
                            <label for="field-fullname" class="cnm-label-small cnm-u-block cnm-mb-2">Full Name</label>
                            <input type="text" id="field-fullname" autocomplete="name" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-u-cursor-disabled" value="<?php echo esc_attr((string) ($studentName ?? '')); ?>" disabled>
                        </div>
                        <div>
                            <label for="field-email" class="cnm-label-small cnm-u-block cnm-mb-2">Email Address</label>
                            <input type="email" id="field-email" autocomplete="email" class="cnm-input cnm-u-w-full cnm-bg-inset cnm-u-cursor-disabled" value="<?php echo esc_attr((string) ($studentEmail ?? '')); ?>" disabled>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-grid-auto-md cnm-gap-3">
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-nickname">Preferred Nickname (Optional)</label>
                            <input type="text" name="nickname" id="field-nickname" autocomplete="nickname" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr($obNickname); ?>" placeholder="What should we call you?" maxlength="40">
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-mobile">Mobile / WhatsApp Number</label>
                            <input type="tel" name="mobile" id="field-mobile" autocomplete="tel" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr((string) ($studentMobile ?? '')); ?>" placeholder="e.g. 98201 45678" required maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                            <div class="cnm-inline-error cnm-text-error cnm-fs-sm cnm-u-mt-1 cnm-u-hidden" id="error-onboard-mobile" role="alert" aria-live="assertive"></div>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-4">
                        <div>
                            <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Dashboard Language</span>
                            <div class="cnm-ob-choice-grid" data-no-i18n="1">
                                <label class="cnm-u-cursor-pointer">
                                    <input type="radio" name="ui_lang" value="en" <?php checked($obLang, 'en'); ?> class="cnm-sr-only" onchange="cnmObSetLang('en')">
                                    <span class="cnm-ob-choice-card<?php echo $obLang === 'en' ? ' is-selected' : ''; ?>" id="card-lang-en">English</span>
                                </label>
                                <label class="cnm-u-cursor-pointer">
                                    <input type="radio" name="ui_lang" value="hi" <?php checked($obLang, 'hi'); ?> class="cnm-sr-only" onchange="cnmObSetLang('hi')">
                                    <span class="cnm-ob-choice-card<?php echo $obLang === 'hi' ? ' is-selected' : ''; ?>" id="card-lang-hi">हिंदी</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Color Theme</span>
                            <div class="cnm-ob-choice-grid">
                                <label class="cnm-u-cursor-pointer">
                                    <input type="radio" name="theme" value="dark" <?php checked($obTheme, 'dark'); ?> class="cnm-sr-only" onchange="cnmObSetTheme('dark')">
                                    <span class="cnm-ob-choice-card<?php echo $obTheme === 'dark' ? ' is-selected' : ''; ?>" id="card-theme-dark">Dark Navy</span>
                                </label>
                                <label class="cnm-u-cursor-pointer">
                                    <input type="radio" name="theme" value="light" <?php checked($obTheme, 'light'); ?> class="cnm-sr-only" onchange="cnmObSetTheme('light')">
                                    <span class="cnm-ob-choice-card<?php echo $obTheme === 'light' ? ' is-selected' : ''; ?>" id="card-theme-light">Daylight Light</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Choose Your Dashboard Style (Switch Anytime in 1 Click)</span>
                        <div class="cnm-ob-choice-grid cnm-grid-auto-md">
                            <label class="cnm-u-cursor-pointer">
                                <input type="radio" name="dashboard_mode" value="simple" <?php checked($obDashMode, 'simple'); ?> class="cnm-sr-only" onchange="document.getElementById('card-mode-simple').classList.add('is-selected');document.getElementById('card-mode-gamified').classList.remove('is-selected');">
                                <span class="cnm-ob-choice-card<?php echo $obDashMode === 'simple' ? ' is-selected' : ''; ?> cnm-u-items-start cnm-text-left cnm-p-3" id="card-mode-simple">
                                    <span>Simple Study Desk</span>
                                    <small class="cnm-fs-sm cnm-fw-medium cnm-opacity-75">Calm, everyday names (Learn, Practice, Mistake Log, Timer) with zero clutter.</small>
                                </span>
                            </label>
                            <label class="cnm-u-cursor-pointer">
                                <input type="radio" name="dashboard_mode" value="gamified" <?php checked($obDashMode, 'gamified'); ?> class="cnm-sr-only" onchange="document.getElementById('card-mode-gamified').classList.add('is-selected');document.getElementById('card-mode-simple').classList.remove('is-selected');">
                                <span class="cnm-ob-choice-card<?php echo $obDashMode === 'gamified' ? ' is-selected' : ''; ?> cnm-u-items-start cnm-text-left cnm-p-3" id="card-mode-gamified">
                                    <span>Gamified Rank Arena</span>
                                    <small class="cnm-fs-sm cnm-fw-medium cnm-opacity-75">Earn XP, squash bugs in Bug Tracker, climb Weekly Leagues &amp; play focus music.</small>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Exam -->
            <div class="onboard-step cnm-u-hidden" id="step-2">
                <h2 class="cnm-title-section cnm-text-gradient cnm-mb-3">Select Target Exam</h2>
                <p class="cnm-text-body cnm-mb-4">Your syllabus map, chapter ratings, and mock tests align directly with your target exam.</p>
                <?php if ($obLocked): ?>
                    <div class="cnm-ob-lock-notice">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Admission Verified — your enrolled exam stream is locked to protect your syllabus progress.</span>
                    </div>
                <?php endif; ?>
                <div class="cnm-u-grid cnm-grid-2 cnm-gap-4">
                    <label class="<?php echo ($obLocked && $obExam !== 'JEE') ? 'cnm-ob-locked-card cnm-u-cursor-disabled' : 'cnm-u-cursor-pointer'; ?>">
                        <input type="radio" name="target_exam" value="JEE" <?php checked($obExam, 'JEE'); ?> class="cnm-sr-only" onchange="updateRadioSelection('JEE')">
                        <div id="card-exam-JEE" class="cnm-card cnm-glass-card cnm-ob-select-card<?php echo $obExam === 'JEE' ? ' is-selected' : ''; ?>">
                            <h3 class="cnm-fs-2xl cnm-u-font-bold cnm-text-primary cnm-mb-2">JEE</h3>
                            <span class="cnm-label-small">Engineering Track</span>
                        </div>
                    </label>
                    <label class="<?php echo ($obLocked && $obExam !== 'NEET') ? 'cnm-ob-locked-card cnm-u-cursor-disabled' : 'cnm-u-cursor-pointer'; ?>">
                        <input type="radio" name="target_exam" value="NEET" <?php checked($obExam, 'NEET'); ?> class="cnm-sr-only" onchange="updateRadioSelection('NEET')">
                        <div id="card-exam-NEET" class="cnm-card cnm-glass-card cnm-ob-select-card<?php echo $obExam === 'NEET' ? ' is-selected' : ''; ?>">
                            <h3 class="cnm-fs-2xl cnm-u-font-bold cnm-text-primary cnm-mb-2">NEET</h3>
                            <span class="cnm-label-small">Medical Track</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- STEP 3: Class & Year -->
            <div class="onboard-step cnm-u-hidden" id="step-3">
                <h2 class="cnm-title-section cnm-text-gradient cnm-mb-3">Select Current Class &amp; Target Year</h2>
                <p class="cnm-text-body cnm-mb-4">Choose the class stage and exam year that match your preparation timeline.</p>
                <?php if ($obLocked): ?>
                    <div class="cnm-ob-lock-notice">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Admission Verified — class and exam year are locked to your enrolled batch.</span>
                    </div>
                <?php endif; ?>
                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-mb-4">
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
                    <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-target-year">Target Exam Year</label>
                    <input type="number" name="target_year" id="field-target-year" class="cnm-input cnm-u-w-full cnm-max-w-xs" value="<?php echo (int) $obYear; ?>" min="2026" max="2032" <?php echo $obLocked ? 'readonly' : ''; ?>>
                </div>
            </div>

            <!-- STEP 4: Goal & Study Rhythm -->
            <div class="onboard-step cnm-u-hidden" id="step-4">
                <h2 class="cnm-title-section cnm-text-gradient cnm-mb-3">Goal &amp; Daily Study Rhythm</h2>
                <p class="cnm-text-body cnm-mb-4">Set your target rank, dream institute, and a realistic daily study rhythm.</p>

                <div class="cnm-u-flex cnm-u-flex-col cnm-gap-4">
                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-target-rank">Target AIR (All India Rank)</label>
                        <input type="number" name="target_rank" id="field-target-rank" class="cnm-input cnm-u-w-full cnm-fs-2xl cnm-u-font-bold cnm-text-gold cnm-p-2 cnm-u-text-center" value="<?php echo (int) $obRank; ?>" min="1" max="100000">
                        <div class="cnm-ob-chip-row" aria-label="Quick Target Rank Presets">
                            <?php foreach ([100, 500, 1000, 5000] as $rPreset): ?>
                                <button type="button" class="cnm-ob-chip" onclick="cnmObPickRank(<?php echo (int) $rPreset; ?>)">AIR &le; <?php echo (int) $rPreset; ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-dream-college">Dream Institute</label>
                        <input type="text" name="dream_college" id="field-dream-college" class="cnm-input cnm-u-w-full" value="<?php echo esc_attr($obDream); ?>" maxlength="80" placeholder="<?php echo esc_attr($obExam === 'NEET' ? 'e.g. AIIMS New Delhi' : 'e.g. IIT Bombay'); ?>">
                        <div class="cnm-ob-chip-row" id="cnmObDreamChips" aria-label="Quick Dream Institute Presets">
                            <?php foreach ($obInitialDreamChips as $inst): ?>
                                <button type="button" class="cnm-ob-chip" onclick="cnmObPickDream('<?php echo esc_js($inst); ?>')"><?php echo esc_html($inst); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cnm-u-grid cnm-grid-auto-md cnm-gap-3">
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-daily-hours">Daily Study Hours</label>
                            <select name="daily_study_hours" id="field-daily-hours" class="cnm-input cnm-u-w-full">
                                <?php foreach ([2, 4, 6, 8] as $dh): ?>
                                    <option value="<?php echo (int) $dh; ?>" <?php selected($obDailyHrs, $dh); ?>><?php echo (int) $dh; ?> hours / day</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-mvd-hours">Light-Day Floor</label>
                            <select name="mvd_hours" id="field-mvd-hours" class="cnm-input cnm-u-w-full">
                                <?php foreach ([1, 1.5, 2] as $mh): ?>
                                    <option value="<?php echo esc_attr((string) $mh); ?>" <?php selected((string) $obMvdHrs, (string) $mh); ?>><?php echo esc_html((string) $mh); ?> hours on low-energy days</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-sprint-mins">Focus Sprint Length</label>
                            <select name="focus_sprint_minutes" id="field-sprint-mins" class="cnm-input cnm-u-w-full">
                                <?php foreach ([25, 50, 90] as $sm): ?>
                                    <option value="<?php echo (int) $sm; ?>" <?php selected($obSprintMins, $sm); ?>><?php echo (int) $sm; ?> minutes</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small cnm-u-block cnm-mb-2" for="field-peak-window">Peak Energy Window</label>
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
                <p class="cnm-text-body cnm-mb-4">Review your setup below and choose where you want to start first.</p>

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

                <div class="cnm-pad-card-sm cnm-radius-md cnm-border cnm-bg-subtle cnm-mb-4 cnm-u-flex cnm-u-items-center cnm-gap-3">
                    <span aria-hidden="true" class="cnm-w-avatar cnm-h-avatar cnm-radius-md cnm-bg-gold-soft cnm-text-gold cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    </span>
                    <div>
                        <?php if (!empty($obPrograms)): ?>
                            <strong class="cnm-u-block cnm-fs-base cnm-text-primary">Enrolled 5R Programs</strong>
                            <small class="cnm-text-secondary"><?php echo esc_html(implode(' · ', $obPrograms)); ?></small>
                        <?php else: ?>
                            <strong class="cnm-u-block cnm-fs-base cnm-text-primary">Current Plan Status</strong>
                            <small class="cnm-text-secondary">Free Tier — Ready for 7-Day All-5R Free Trial</small>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <span class="cnm-label-small cnm-u-block cnm-u-mb-2">Where would you like to start?</span>
                    <div class="cnm-ob-choice-grid">
                        <label class="cnm-u-cursor-pointer">
                            <input type="radio" name="launch_destination" value="today" checked class="cnm-sr-only" onchange="cnmObSetDest('today')">
                            <span class="cnm-ob-choice-card is-selected" id="card-dest-today">Today's Plan</span>
                        </label>
                        <label class="cnm-u-cursor-pointer">
                            <input type="radio" name="launch_destination" value="reconnect" class="cnm-sr-only" onchange="cnmObSetDest('reconnect')">
                            <span class="cnm-ob-choice-card" id="card-dest-reconnect">First Concept Lesson</span>
                        </label>
                        <label class="cnm-u-cursor-pointer">
                            <input type="radio" name="launch_destination" value="rank_snapshot" class="cnm-sr-only" onchange="cnmObSetDest('rank_snapshot')">
                            <span class="cnm-ob-choice-card" id="card-dest-rank_snapshot">Rank Snapshot</span>
                        </label>
                    </div>
                </div>

                <input type="hidden" name="activate_free_trial" id="field-activate-trial" value="0">
                <?php
                $obTrialState = is_array($trialStatus ?? null) ? (string) ($trialStatus['state'] ?? 'eligible') : (function_exists('cnm_get_student_trial_status') ? (string) (cnm_get_student_trial_status(0)['state'] ?? 'eligible') : 'eligible');
                if ($obTrialState === '' || $obTrialState === 'eligible'): ?>
                    <div id="cnmObTrialCard" class="cnm-mt-4 cnm-pad-card-sm cnm-radius-md cnm-border-gold cnm-bg-gold-tint cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-gap-3 cnm-u-flex-wrap">
                        <div class="cnm-flex-min-md">
                            <strong class="cnm-u-block cnm-fs-base cnm-text-gold cnm-u-mb-1">7-Day Free Trial Available</strong>
                            <small class="cnm-u-block cnm-text-secondary cnm-mb-2">Explore starter tools across all 5 programs for 7 days — no payment required today.</small>
                            <small class="cnm-u-block cnm-text-success cnm-u-font-semi">&#10003; &#8377;0 today &middot; &#10003; No auto-debit &middot; &#10003; 100% progress saved forever</small>
                        </div>
                        <button type="submit" id="btn-submit-trial" class="cnm-btn cnm-btn-primary cnm-min-h-touch cnm-pad-btn" onclick="var f=document.getElementById('field-activate-trial'); if(f) f.value='1';">
                            Start 7-Day Free Trial &amp; Launch &rarr;
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer Navigation -->
            <div class="cnm-onboard-actions cnm-u-flex cnm-u-justify-between cnm-u-gap-3 cnm-border-t cnm-pt-6 cnm-mt-6">
                <button type="button" id="btn-prev" class="cnm-btn cnm-btn-secondary cnm-invisible cnm-min-h-touch cnm-w-sm" onclick="navigateStep(-1)">Back</button>
                <button type="button" id="btn-next" class="cnm-btn cnm-btn-primary cnm-min-h-touch cnm-w-sm" onclick="navigateStep(1)">Next Step</button>
                <button type="submit" id="btn-submit" class="cnm-btn cnm-btn-primary cnm-u-hidden cnm-min-h-touch cnm-w-md cnm-bg-card cnm-text-gold-ink cnm-bc-success">
                    <?php echo $obReview ? 'Save & Return' : 'Complete Setup'; ?>
                </button>
            </div>
        </form>
    </div>
</main>

<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
