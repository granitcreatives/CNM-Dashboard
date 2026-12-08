<?php
/**
 * Shared Component: 6-Tab Student Settings Hub
 *
 * Rendered both at standalone `/dashboard/settings` and inside `overview.php#page-settings`.
 * Preserves backward-compatible wrapper IDs (#cnmOperatorPrefsPanel, #cnm-settings-form,
 * #settings_display_name, #cnmSettingsLangPrefCard, #cnmSettingsPlaybackSpeedBar,
 * #cnmSettingsSoundFxToggle, #settings_email_digests, #settings_mission_pings,
 * #settings_radar_alerts, #settings_sponsor_alerts).
 */
if (!defined('ABSPATH')) {
    exit;
}

$targetStudentId = (int) ($studentId ?? ($dto->studentId ?? get_current_user_id()));
$viewData = function_exists('cnm_get_student_settings_view_data')
    ? cnm_get_student_settings_view_data($targetStudentId)
    : [];

$currentUser = $targetStudentId > 0 ? get_userdata($targetStudentId) : wp_get_current_user();
$isReadOnly = (bool) ($viewData['is_read_only'] ?? (function_exists('cnm_is_lang_observer_mode') ? cnm_is_lang_observer_mode($targetStudentId) : false));
$displayName = (string) ($viewData['display_name'] ?? ($currentUser ? $currentUser->display_name : 'Student'));
$userEmail = (string) ($viewData['user_email'] ?? ($currentUser ? $currentUser->user_email : ''));

$admission = is_array($viewData['admission'] ?? null) ? $viewData['admission'] : [];
$targetExam = (string) ($admission['target_exam'] ?? (get_user_meta($targetStudentId, 'cnm_target_exam', true) ?: 'JEE Main'));
$targetYear = (string) ($admission['target_year'] ?? (get_user_meta($targetStudentId, 'cnm_target_year', true) ?: '2027'));
$academicClass = (string) ($admission['academic_class'] ?? (get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: 'Class 12'));
$isNeetStream = stripos($targetExam, 'NEET') !== false;

$goal = is_array($viewData['goal'] ?? null) ? $viewData['goal'] : [];
$dreamCollege = (string) ($goal['dream_college'] ?? ($isNeetStream ? 'AIIMS Delhi' : 'IIT Bombay (CSE)'));
$targetAir = (int) ($goal['target_air'] ?? 500);
$timezone = (string) ($goal['timezone'] ?? (get_user_meta($targetStudentId, 'cnm_timezone', true) ?: 'Asia/Kolkata'));

$prefs = is_array($viewData['prefs'] ?? null) ? $viewData['prefs'] : [];
$appPrefs = is_array($prefs['appearance'] ?? null) ? $prefs['appearance'] : [];
$rhythmPrefs = is_array($prefs['study_rhythm'] ?? null) ? $prefs['study_rhythm'] : [];
$toolPrefs = is_array($prefs['tools'] ?? null) ? $prefs['tools'] : [];
$notifPrefs = is_array($prefs['notifications'] ?? null) ? $prefs['notifications'] : [];

$theme = ($appPrefs['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$dashboardMode = ($appPrefs['dashboard_mode'] ?? 'simple') === 'gamified' ? 'gamified' : 'simple';
$canUseGamified = (bool) ($viewData['can_use_gamified'] ?? (function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($targetStudentId) : true));
$privacyPrefs = is_array($prefs['privacy'] ?? null) ? $prefs['privacy'] : [];
$leaderboardMode = in_array(($privacyPrefs['leaderboard_mode'] ?? 'callsign'), ['callsign', 'anonymous', 'hidden'], true) ? (string) $privacyPrefs['leaderboard_mode'] : 'callsign';
$examMonthAutoCalm = array_key_exists('exam_month_auto_calm', $privacyPrefs) ? (bool) $privacyPrefs['exam_month_auto_calm'] : true;
$arenaCallsign = (string) ($viewData['arena_callsign'] ?? (function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($targetStudentId) : 'Quantum_Scholar'));
$musicEnabled = !empty($toolPrefs['music_enabled']);
$musicTrack = (string) ($toolPrefs['music_track'] ?? 'auto');
$musicAutoMatch = array_key_exists('music_auto_match', $toolPrefs) ? (bool) $toolPrefs['music_auto_match'] : true;
$musicAutoDuck = array_key_exists('music_auto_duck', $toolPrefs) ? (bool) $toolPrefs['music_auto_duck'] : true;
$sfxEnabled = array_key_exists('sfx_enabled', $toolPrefs) ? (bool) $toolPrefs['sfx_enabled'] : true;
$uiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($targetStudentId) : (($appPrefs['lang'] ?? 'en') === 'hi' ? 'hi' : 'en');
$fontScale = in_array(($appPrefs['font_scale'] ?? 'md'), ['md', 'lg', 'xl'], true) ? $appPrefs['font_scale'] : 'md';
$density = ($appPrefs['density'] ?? 'comfortable') === 'compact' ? 'compact' : 'comfortable';
$sidebarDefault = ($appPrefs['sidebar_default'] ?? 'expanded') === 'collapsed' ? 'collapsed' : 'expanded';
$startView = in_array(($appPrefs['start_view'] ?? 'today'), ['today', 'daily_missions', 'reconnect', 'reinforce'], true) ? $appPrefs['start_view'] : 'today';
$reducedMotion = !empty($appPrefs['reduced_motion']);

$vibeMode = in_array(($rhythmPrefs['vibe_mode'] ?? 'flow'), ['beast', 'flow', 'mvd'], true) ? $rhythmPrefs['vibe_mode'] : 'flow';
$defaultFocusMins = in_array((int) ($rhythmPrefs['default_focus_minutes'] ?? 25), [25, 50, 90], true) ? (int) $rhythmPrefs['default_focus_minutes'] : 25;
$missionsFocusView = ($rhythmPrefs['missions_focus_view'] ?? 'list') === 'single' ? 'single' : 'list';
$batchCap = in_array((int) ($rhythmPrefs['batch_cap'] ?? 5), [3, 5, 0], true) ? (int) $rhythmPrefs['batch_cap'] : 5;

$playbackSpeed = (float) ($toolPrefs['playback_speed'] ?? 1.0);
$autoCaptions = !empty($toolPrefs['auto_captions']);
$cinemaDimmer = !empty($toolPrefs['cinema_dimmer']);
$calmTimers = !empty($toolPrefs['calm_timers']);
$risePreExamBreathing = !empty($toolPrefs['rise_pre_exam_breathing']);
$soundChimes = array_key_exists('sound_chimes', $toolPrefs) ? (bool) $toolPrefs['sound_chimes'] : true;
$focusSoundscape = in_array(($toolPrefs['focus_soundscape'] ?? 'off'), ['off', 'brown', 'rain', 'hum'], true) ? $toolPrefs['focus_soundscape'] : 'off';
$focusVolume = max(0, min(100, (int) ($toolPrefs['focus_volume'] ?? 45)));

$inappWeeklyReview = array_key_exists('inapp_weekly_review', $notifPrefs) ? (bool) $notifPrefs['inapp_weekly_review'] : true;
$inappDueRecall = array_key_exists('inapp_due_recall', $notifPrefs) ? (bool) $notifPrefs['inapp_due_recall'] : true;
$inappLiveBanner = array_key_exists('inapp_live_banner', $notifPrefs) ? (bool) $notifPrefs['inapp_live_banner'] : true;
$emailDigests = array_key_exists('email_digests', $notifPrefs) ? (bool) $notifPrefs['email_digests'] : true;
$emailLiveReminders = array_key_exists('email_live_reminders', $notifPrefs) ? (bool) $notifPrefs['email_live_reminders'] : true;
$emailDoubtReplies = array_key_exists('email_doubt_replies', $notifPrefs) ? (bool) $notifPrefs['email_doubt_replies'] : true;
$sponsorAlerts = array_key_exists('sponsor_alerts', $notifPrefs) ? (bool) $notifPrefs['sponsor_alerts'] : true;

$weeklyAvail = is_array($viewData['weekly_availability'] ?? null) ? $viewData['weekly_availability'] : [];
$dailyHours = is_array($weeklyAvail['daily_hours'] ?? null) ? $weeklyAvail['daily_hours'] : [
    'mon' => 4, 'tue' => 4, 'wed' => 4, 'thu' => 4, 'fri' => 4, 'sat' => 6, 'sun' => 4,
];
$weeklyTotal = (float) ($weeklyAvail['weekly_total'] ?? array_sum($dailyHours));

$mvdFloor = is_array($viewData['mvd_floor'] ?? null) ? $viewData['mvd_floor'] : [];
$mvdHours = (float) ($mvdFloor['mvd_hours'] ?? 2.0);
$mentorShares = is_array($viewData['mentor_shares'] ?? null) ? $viewData['mentor_shares'] : [];
$activeSessionsCount = max(1, (int) ($viewData['active_sessions_count'] ?? 1));

$dreamPresets = $isNeetStream
    ? ['AIIMS Delhi', 'CMC Vellore', 'JIPMER Puducherry', 'MAMC Delhi']
    : ['IIT Bombay (CSE)', 'IIT Delhi', 'IIT Madras', 'NIT Trichy'];

$disabledAttr = $isReadOnly ? 'disabled aria-disabled="true"' : '';
?>
<section class="cnm-set-shell" id="cnmSettingsHub" data-read-only="<?php echo $isReadOnly ? '1' : '0'; ?>">
    <header class="cnm-set-header">
        <div>
            <div class="cnm-set-eyebrow">STUDENT SETTINGS</div>
            <h1 class="cnm-set-title">Settings &amp; Study Preferences</h1>
            <p class="cnm-set-subtitle">Customize your workspace appearance, daily study rhythm, 5R tool defaults, and privacy controls.</p>
        </div>
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
            <a href="<?php echo esc_url(site_url('/dashboard/profile')); ?>" class="cnm-set-btn-secondary cnm-no-underline">View Profile &amp; Account</a>
            <div class="cnm-set-save-status" id="cnmSettingsSaveStatus" role="status" aria-live="polite" hidden>✓ Saved</div>
        </div>
    </header>

    <?php if ($isReadOnly): ?>
        <div class="cnm-set-readonly-banner" role="note">
            Observer preview mode — theme and language preview work in this browser tab only; student account settings cannot be modified.
        </div>
    <?php endif; ?>

    <div class="cnm-set-layout" id="cnmOperatorPrefsPanel" role="region" aria-label="Student Settings Hub">
        <!-- Left Sticky 6-Tab Navigation -->
        <nav class="cnm-set-nav" role="tablist" aria-label="Settings Categories">
            <button type="button" class="cnm-set-tab is-active" role="tab" aria-selected="true" aria-controls="cnmSetPaneProfile" data-set-tab="profile">
                <span aria-hidden="true">👤</span><span>Profile &amp; Goal</span>
            </button>
            <button type="button" class="cnm-set-tab" role="tab" aria-selected="false" aria-controls="cnmSetPaneAppearance" data-set-tab="appearance">
                <span aria-hidden="true">🎨</span><span>Appearance &amp; Workspace</span>
            </button>
            <button type="button" class="cnm-set-tab" role="tab" aria-selected="false" aria-controls="cnmSetPaneRhythm" data-set-tab="rhythm">
                <span aria-hidden="true">⚡</span><span>Study Rhythm &amp; Capacity</span>
            </button>
            <button type="button" class="cnm-set-tab" role="tab" aria-selected="false" aria-controls="cnmSetPaneTools" data-set-tab="tools">
                <span aria-hidden="true">🛠️</span><span>5R Tool Defaults</span>
            </button>
            <button type="button" class="cnm-set-tab" role="tab" aria-selected="false" aria-controls="cnmSetPaneNotifications" data-set-tab="notifications">
                <span aria-hidden="true">🔔</span><span>Notifications &amp; Nudges</span>
            </button>
            <button type="button" class="cnm-set-tab" role="tab" aria-selected="false" aria-controls="cnmSetPanePrivacy" data-set-tab="privacy">
                <span aria-hidden="true">🛡️</span><span>Privacy &amp; Security</span>
            </button>
        </nav>

        <!-- Main Panels -->
        <div class="cnm-set-panels" id="cnm-settings-form">
            <!-- ============================================================ -->
            <!-- TAB 1: PROFILE & GOAL -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPaneProfile" role="tabpanel" data-set-pane="profile">
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Admission Profile</h2>
                            <p class="cnm-set-card-desc">Verified enrollment details linked to your curriculum and syllabus.</p>
                        </div>
                        <span class="cnm-set-lock-badge">🔒 Admission Verified</span>
                    </div>
                    <div class="cnm-set-admission-grid">
                        <div class="cnm-set-admission-item">
                            <span class="cnm-set-admission-label">Target Exam</span>
                            <span class="cnm-set-admission-val" id="cnmSetAdmissionExam"><?php echo esc_html($targetExam); ?></span>
                        </div>
                        <div class="cnm-set-admission-item">
                            <span class="cnm-set-admission-label">Target Year</span>
                            <span class="cnm-set-admission-val" id="cnmSetAdmissionYear"><?php echo esc_html($targetYear); ?></span>
                        </div>
                        <div class="cnm-set-admission-item">
                            <span class="cnm-set-admission-label">Class</span>
                            <span class="cnm-set-admission-val" id="cnmSetAdmissionClass"><?php echo esc_html($academicClass); ?></span>
                        </div>
                        <div class="cnm-set-admission-item">
                            <span class="cnm-set-admission-label">Email</span>
                            <span class="cnm-set-admission-val" id="cnmSetAdmissionEmail"><?php echo esc_html($userEmail); ?></span>
                        </div>
                    </div>
                    <p class="cnm-set-help-note">
                        Set at admission · Need help? <a href="<?php echo esc_url(site_url('/dashboard#support')); ?>">Open Support</a>
                    </p>
                </div>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Personal Profile &amp; Target Goal</h2>
                            <p class="cnm-set-card-desc">Updates your dashboard greeting, dream target badge, and study clock timezone.</p>
                        </div>
                    </div>
                    <div class="cnm-set-form-grid">
                        <div class="cnm-set-field">
                            <label for="settings_display_name">Display Name</label>
                            <input type="text" class="cnm-set-input" id="settings_display_name" name="display_name" value="<?php echo esc_attr($displayName); ?>" maxlength="80" <?php echo $disabledAttr; ?>>
                        </div>
                        <div class="cnm-set-field">
                            <label for="cnmSetDreamCollege">Dream Institute</label>
                            <input type="text" class="cnm-set-input" id="cnmSetDreamCollege" name="dream_college" value="<?php echo esc_attr($dreamCollege); ?>" maxlength="100" <?php echo $disabledAttr; ?>>
                        </div>
                        <div class="cnm-set-field">
                            <label for="cnmSetTargetAir">Target AIR</label>
                            <input type="number" class="cnm-set-input" id="cnmSetTargetAir" name="target_air" min="1" max="500000" value="<?php echo (int) $targetAir; ?>" <?php echo $disabledAttr; ?>>
                        </div>
                        <div class="cnm-set-field">
                            <label for="cnmSetTimezone">Study Timezone</label>
                            <select class="cnm-set-select" id="cnmSetTimezone" name="timezone" <?php echo $disabledAttr; ?>>
                                <?php
                                $tzOptions = [
                                    'Asia/Kolkata'     => 'India Standard Time (IST · Asia/Kolkata)',
                                    'Asia/Dubai'       => 'Gulf Standard Time (GST · Asia/Dubai)',
                                    'Asia/Singapore'   => 'Singapore Time (SGT · Asia/Singapore)',
                                    'Europe/London'    => 'United Kingdom (GMT/BST · Europe/London)',
                                    'America/New_York' => 'US Eastern (ET · America/New_York)',
                                ];
                                foreach ($tzOptions as $tzVal => $tzLabel): ?>
                                    <option value="<?php echo esc_attr($tzVal); ?>" <?php selected($timezone, $tzVal); ?>><?php echo esc_html($tzLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="cnm-set-presets" aria-label="Suggested Dream Institutes">
                        <?php foreach ($dreamPresets as $preset): ?>
                            <button type="button" class="cnm-set-preset-chip" data-set-dream-preset="<?php echo esc_attr($preset); ?>" <?php echo $disabledAttr; ?>>
                                <?php echo esc_html($preset); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!$isReadOnly): ?>
                        <div class="cnm-u-mt-4">
                            <button type="button" class="cnm-set-btn-primary" id="cnmSetSaveProfileBtn">Save Profile &amp; Goal</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 2: APPEARANCE & WORKSPACE -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPaneAppearance" role="tabpanel" data-set-pane="appearance" hidden>
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Appearance &amp; Workspace</h2>
                            <p class="cnm-set-card-desc">Changes apply instantly across every 5R program screen.</p>
                        </div>
                    </div>

                    <div class="cnm-set-row" id="cnmSettingsDashboardModeRow">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label" data-cnm-lex="settings.mode_card_title">Dashboard Style (Simple vs. Gamified)</span>
                            <span class="cnm-set-row-sub">Choose Simple Study Desk (everyday plain language, zero clutter) or Gamified Rank Arena (XP, Bug Tracker, Leagues, adaptive music). Your data stays 100% synced.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Dashboard Style">
                            <button type="button" class="cnm-set-seg-btn<?php echo $dashboardMode === 'simple' ? ' is-active' : ''; ?>" data-cnm-mode-btn="simple" data-pref-group="appearance" data-pref-key="dashboard_mode" data-pref-val="simple" aria-pressed="<?php echo $dashboardMode === 'simple' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Simple Desk</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $dashboardMode === 'gamified' ? ' is-active' : ''; ?>" data-cnm-mode-btn="gamified" data-pref-group="appearance" data-pref-key="dashboard_mode" data-pref-val="gamified" aria-pressed="<?php echo $dashboardMode === 'gamified' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Gamified Arena<?php echo !$canUseGamified ? ' (Trial)' : ''; ?></button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Color Theme</span>
                            <span class="cnm-set-row-sub">Switch between Dark Navy and high-contrast Daylight Light mode.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Color Theme">
                            <button type="button" class="cnm-set-seg-btn<?php echo $theme === 'dark' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="theme" data-pref-val="dark" aria-pressed="<?php echo $theme === 'dark' ? 'true' : 'false'; ?>">Dark Navy</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $theme === 'light' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="theme" data-pref-val="light" aria-pressed="<?php echo $theme === 'light' ? 'true' : 'false'; ?>">Daylight Light</button>
                        </div>
                    </div>

                    <div class="cnm-set-row" id="cnmSettingsLangPrefCard">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Dashboard Language</span>
                            <span class="cnm-set-row-sub">Switch the entire student workspace between English and Hindi.</span>
                        </div>
                        <div class="cnm-lang-toggle cnm-lang-toggle--settings" id="cnmLangToggle_settings" role="group" aria-label="Dashboard Language" data-no-i18n="1">
                            <button type="button" class="cnm-lang-btn<?php echo $uiLang !== 'hi' ? ' is-active' : ''; ?>" data-cnm-lang-btn="en" aria-pressed="<?php echo $uiLang !== 'hi' ? 'true' : 'false'; ?>">English</button>
                            <button type="button" class="cnm-lang-btn<?php echo $uiLang === 'hi' ? ' is-active' : ''; ?>" data-cnm-lang-btn="hi" aria-pressed="<?php echo $uiLang === 'hi' ? 'true' : 'false'; ?>">हिंदी</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Reading Text Size</span>
                            <span class="cnm-set-row-sub">Adjust base font scale for comfortable long study sessions.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Reading Text Size">
                            <button type="button" class="cnm-set-seg-btn<?php echo $fontScale === 'md' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="font_scale" data-pref-val="md" aria-pressed="<?php echo $fontScale === 'md' ? 'true' : 'false'; ?>">Normal</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $fontScale === 'lg' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="font_scale" data-pref-val="lg" aria-pressed="<?php echo $fontScale === 'lg' ? 'true' : 'false'; ?>">Medium</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $fontScale === 'xl' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="font_scale" data-pref-val="xl" aria-pressed="<?php echo $fontScale === 'xl' ? 'true' : 'false'; ?>">Large</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Layout Density</span>
                            <span class="cnm-set-row-sub">Choose spacious cards or a tighter view that fits more on screen.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Layout Density">
                            <button type="button" class="cnm-set-seg-btn<?php echo $density === 'comfortable' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="density" data-pref-val="comfortable" aria-pressed="<?php echo $density === 'comfortable' ? 'true' : 'false'; ?>">Comfortable</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $density === 'compact' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="density" data-pref-val="compact" aria-pressed="<?php echo $density === 'compact' ? 'true' : 'false'; ?>">Compact</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Sidebar Default</span>
                            <span class="cnm-set-row-sub">Start with the left navigation rail expanded or collapsed.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Sidebar Default">
                            <button type="button" class="cnm-set-seg-btn<?php echo $sidebarDefault === 'expanded' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="sidebar_default" data-pref-val="expanded" aria-pressed="<?php echo $sidebarDefault === 'expanded' ? 'true' : 'false'; ?>">Expanded</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $sidebarDefault === 'collapsed' ? ' is-active' : ''; ?>" data-pref-group="appearance" data-pref-key="sidebar_default" data-pref-val="collapsed" aria-pressed="<?php echo $sidebarDefault === 'collapsed' ? 'true' : 'false'; ?>">Collapsed</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Default Start Screen</span>
                            <span class="cnm-set-row-sub">Which workspace opens first when you visit the dashboard.</span>
                        </div>
                        <select class="cnm-set-select cnm-max-w-xs" id="cnmSetStartView" data-pref-select="appearance.start_view" <?php echo $disabledAttr; ?>>
                            <option value="today" <?php selected($startView, 'today'); ?>>Today's Plan</option>
                            <option value="daily_missions" <?php selected($startView, 'daily_missions'); ?>>Daily Missions (REFOCUS)</option>
                            <option value="reconnect" <?php selected($startView, 'reconnect'); ?>>Learn (RECONNECT)</option>
                            <option value="reinforce" <?php selected($startView, 'reinforce'); ?>>Practice (REINFORCE)</option>
                        </select>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Motion &amp; Celebrations</span>
                            <span class="cnm-set-row-sub">Reduce animations and disable celebratory micro-bursts.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="cnmSetReducedMotion" data-pref-toggle="appearance.reduced_motion" <?php checked($reducedMotion); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 3: STUDY RHYTHM & CAPACITY -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPaneRhythm" role="tabpanel" data-set-pane="rhythm" hidden>
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Daily Rhythm &amp; Study Capacity</h2>
                            <p class="cnm-set-card-desc">Controls your Today energy mode, REFOCUS weekly capacity, and REWIRE light-day floor.</p>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Default Daily Energy Mode</span>
                            <span class="cnm-set-row-sub">Sets your default daily pace on the Today workspace.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Default Daily Energy Mode">
                            <button type="button" class="cnm-set-seg-btn<?php echo $vibeMode === 'beast' ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="vibe_mode" data-pref-val="beast" aria-pressed="<?php echo $vibeMode === 'beast' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>High Focus</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $vibeMode === 'flow' ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="vibe_mode" data-pref-val="flow" aria-pressed="<?php echo $vibeMode === 'flow' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Balanced</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $vibeMode === 'mvd' ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="vibe_mode" data-pref-val="mvd" aria-pressed="<?php echo $vibeMode === 'mvd' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Light Day</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Default Focus Block Duration</span>
                            <span class="cnm-set-row-sub">Pre-selects your Focus Sprint length across Today and REFOCUS.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Default Focus Block Duration">
                            <button type="button" class="cnm-set-seg-btn<?php echo $defaultFocusMins === 25 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="default_focus_minutes" data-pref-val="25" aria-pressed="<?php echo $defaultFocusMins === 25 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>25m</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $defaultFocusMins === 50 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="default_focus_minutes" data-pref-val="50" aria-pressed="<?php echo $defaultFocusMins === 50 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>50m</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $defaultFocusMins === 90 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="default_focus_minutes" data-pref-val="90" aria-pressed="<?php echo $defaultFocusMins === 90 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>90m</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Daily Missions View</span>
                            <span class="cnm-set-row-sub">Open Daily Missions in One Task at a Time mode or Full List.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Daily Missions View">
                            <button type="button" class="cnm-set-seg-btn<?php echo $missionsFocusView === 'single' ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="missions_focus_view" data-pref-val="single" aria-pressed="<?php echo $missionsFocusView === 'single' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>One Task at a Time</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $missionsFocusView === 'list' ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="missions_focus_view" data-pref-val="list" aria-pressed="<?php echo $missionsFocusView === 'list' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Full List</button>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Daily Review &amp; Retry Batch Cap</span>
                            <span class="cnm-set-row-sub">Limit how many revision or retry cards appear at once.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Daily Review Batch Cap">
                            <button type="button" class="cnm-set-seg-btn<?php echo $batchCap === 3 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="batch_cap" data-pref-val="3" aria-pressed="<?php echo $batchCap === 3 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>3</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $batchCap === 5 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="batch_cap" data-pref-val="5" aria-pressed="<?php echo $batchCap === 5 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>5</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $batchCap === 0 ? ' is-active' : ''; ?>" data-pref-group="study_rhythm" data-pref-key="batch_cap" data-pref-val="0" aria-pressed="<?php echo $batchCap === 0 ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Show All</button>
                        </div>
                    </div>
                </div>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Weekly Study Availability &amp; Light-Day Floor</h2>
                            <p class="cnm-set-card-desc">Syncs directly with REFOCUS Weekly Planner and REWIRE Light-Day Plan.</p>
                        </div>
                        <strong id="cnmSetWeeklyTotalBadge" class="cnm-text-gold cnm-fs-base"><?php echo esc_html(number_format($weeklyTotal, 1)); ?>h / week</strong>
                    </div>

                    <div class="cnm-set-week-grid">
                        <?php
                        $days = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];
                        foreach ($days as $dk => $dl): ?>
                            <div class="cnm-set-day-box">
                                <label for="cnmSetDay_<?php echo esc_attr($dk); ?>"><?php echo esc_html($dl); ?></label>
                                <input type="number" id="cnmSetDay_<?php echo esc_attr($dk); ?>" data-week-day="<?php echo esc_attr($dk); ?>" min="0" max="16" step="0.5" value="<?php echo esc_attr((string) ($dailyHours[$dk] ?? 4)); ?>" <?php echo $disabledAttr; ?>>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Light-Day Floor Hours</span>
                            <span class="cnm-set-row-sub">Minimum study floor on low-energy or recovery days (1.0h – 4.5h).</span>
                        </div>
                        <input type="number" class="cnm-set-input cnm-max-w-xs" id="cnmSetMvdHours" min="1" max="4.5" step="0.5" value="<?php echo esc_attr((string) $mvdHours); ?>" <?php echo $disabledAttr; ?>>
                    </div>

                    <?php if (!$isReadOnly): ?>
                        <div class="cnm-u-mt-3">
                            <button type="button" class="cnm-set-btn-primary" id="cnmSetSaveCapacityBtn">Save Study Capacity</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 4: 5R TOOL DEFAULTS -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPaneTools" role="tabpanel" data-set-pane="tools" hidden>
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">5R Tool Defaults &amp; Audio</h2>
                            <p class="cnm-set-card-desc">Applied automatically when you open RECONNECT, REINFORCE, REFOCUS, REWIRE, or RISE.</p>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">RECONNECT Lecture Speed</span>
                            <span class="cnm-set-row-sub">Default playback speed when opening concept lessons.</span>
                        </div>
                        <div class="cnm-set-seg" id="cnmSettingsPlaybackSpeedBar" role="group" aria-label="Default Lecture Playback Speed">
                            <?php foreach ([0.75, 1, 1.25, 1.5, 1.75, 2] as $spd): ?>
                                <button type="button"
                                        class="cnm-set-seg-btn<?php echo abs($playbackSpeed - $spd) < 0.01 ? ' is-active' : ''; ?>"
                                        data-playback-speed="<?php echo esc_attr((string) $spd); ?>"
                                        data-pref-group="tools"
                                        data-pref-key="playback_speed"
                                        data-pref-val="<?php echo esc_attr((string) $spd); ?>"
                                        aria-pressed="<?php echo abs($playbackSpeed - $spd) < 0.01 ? 'true' : 'false'; ?>"
                                        <?php echo $disabledAttr; ?>>
                                    <?php echo esc_html($spd . 'x'); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Auto-Captions (RECONNECT)</span>
                            <span class="cnm-set-row-sub">Enable lecture captions automatically when available.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="tools.auto_captions" <?php checked($autoCaptions); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Cinema Dimmer (RECONNECT)</span>
                            <span class="cnm-set-row-sub">Dim surrounding workspace panels while watching concept lessons.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="tools.cinema_dimmer" <?php checked($cinemaDimmer); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Calm Timer Mode (REINFORCE)</span>
                            <span class="cnm-set-row-sub">Hide ticking per-question countdown pressure during practice sets.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="tools.calm_timers" <?php checked($calmTimers); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Pre-Exam 60s Breathing Prompt (RISE)</span>
                            <span class="cnm-set-row-sub">Offer a 60-second calm breathing reset before starting timed rehearsals.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="tools.rise_pre_exam_breathing" <?php checked($risePreExamBreathing); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Completion Chimes (Unified Audio)</span>
                            <span class="cnm-set-row-sub">Play subtle chimes when finishing tasks, recalls, and focus blocks.</span>
                        </div>
                        <button type="button" class="cnm-set-btn-secondary" id="cnmSettingsSoundFxToggle" data-pref-bool-btn="tools.sound_chimes" aria-pressed="<?php echo $soundChimes ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>
                            <?php echo $soundChimes ? '🔊 Sound FX: ON' : '🔇 Sound FX: OFF'; ?>
                        </button>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Default Focus Block Soundscape</span>
                            <span class="cnm-set-row-sub">Ambient background sound when launching REFOCUS Focus Blocks.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Default Focus Block Soundscape">
                            <?php foreach (['off' => 'Off', 'brown' => 'Brown', 'rain' => 'Rain', 'hum' => '40Hz Hum'] as $sVal => $sLabel): ?>
                                <button type="button" class="cnm-set-seg-btn<?php echo $focusSoundscape === $sVal ? ' is-active' : ''; ?>" data-pref-group="tools" data-pref-key="focus_soundscape" data-pref-val="<?php echo esc_attr($sVal); ?>" aria-pressed="<?php echo $focusSoundscape === $sVal ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>
                                    <?php echo esc_html($sLabel); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Focus Soundscape Volume (<span id="cnmSetVolumeReadout"><?php echo (int) $focusVolume; ?></span>%)</span>
                            <span class="cnm-set-row-sub">Default ambient audio level for Focus Blocks and Adaptive Study Music.</span>
                        </div>
                        <input type="range" id="cnmSetFocusVolume" min="0" max="100" step="5" value="<?php echo (int) $focusVolume; ?>" data-pref-range="tools.focus_volume" <?php echo $disabledAttr; ?> class="cnm-w-md cnm-u-minh-44">
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Adaptive Study Music (Gamified Mode)</span>
                            <span class="cnm-set-row-sub">Match music and soundscapes automatically to Focus Reactor, Training Arena, Bug Tracker, and Bio-Reset.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="cnmSetMusicAutoMatch" data-pref-toggle="tools.music_auto_match" <?php checked($musicAutoMatch); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Auto-Pause Music During Video Lessons &amp; Exams</span>
                            <span class="cnm-set-row-sub">Smoothly ducks background music whenever a lecture plays, a mentor call starts, or a timed mock begins.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="cnmSetMusicAutoDuck" data-pref-toggle="tools.music_auto_duck" <?php checked($musicAutoDuck); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Gamified Micro-SFX (XP &amp; Bug Squash Chimes)</span>
                            <span class="cnm-set-row-sub">Crisp synthesized chimes on XP gains, squashed bugs, and level ups.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="cnmSetSfxEnabled" data-pref-toggle="tools.sfx_enabled" <?php checked($sfxEnabled); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>
            </div>

            <?php require __DIR__ . '/partials/settings-hub-privacy-notifs.php'; ?>
        </div>
    </div>
</section>
