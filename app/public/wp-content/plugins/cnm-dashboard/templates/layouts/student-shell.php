<?php
/**
 * Master Student Shell Layout
 *
 * Wraps Student OS LMS views (Catalogue, Outline, Lesson Player) within the
 * approved shared visual system and sidebar navigation.
 *
 * @var string $content Content of the child view.
 * @var string $title Page title.
 * @var string $breadcrumb Navigation breadcrumb.
 * @var string $active_target Active navigation item (defaults to 'learn').
 */

$assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
$app_css_url = $assets ? $assets->getStyleUrl('css/app.css') : '';
$app_js_url  = $assets ? $assets->getScriptUrl('js/app.js') : '';
$version = function_exists('cnm_config') ? cnm_config('app.version', '1.1.0') : '1.1.0';

$targetStudentId = (int) ($studentId ?? get_current_user_id());
$authz = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class) : null;

$currentUser = get_userdata($targetStudentId);
$studentDisplayName = $currentUser ? $currentUser->display_name : 'Student';
$cleanDisplayName = trim((string) preg_replace('/\s*\([^)]*\)\s*/', ' ', (string) $studentDisplayName));
$nameParts = array_values(array_filter(preg_split('/\s+/', $cleanDisplayName) ?: []));
$studentInitials = count($nameParts) >= 2
    ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[count($nameParts) - 1], 0, 1))
    : (strtoupper(substr($cleanDisplayName, 0, 2)) ?: 'ST');

$rawDreamMeta = $targetStudentId > 0 ? get_user_meta($targetStudentId, 'cnm_dream_target', true) : [];
if (is_string($rawDreamMeta) && $rawDreamMeta !== '') {
    $decodedDreamMeta = json_decode($rawDreamMeta, true);
    if (is_array($decodedDreamMeta)) {
        $rawDreamMeta = $decodedDreamMeta;
    }
}
$canonicalTargetExam = null;
if (is_array($rawDreamMeta)) {
    $metaExamLabel = trim((string) ($rawDreamMeta['exam_label'] ?? ''));
    if ($metaExamLabel !== '') {
        $canonicalTargetExam = $metaExamLabel;
    } else {
        $metaExamType = trim((string) ($rawDreamMeta['exam_type'] ?? ''));
        $metaTargetYear = (int) ($rawDreamMeta['target_year'] ?? 0);
        if ($metaExamType !== '') {
            $normalizedType = (stripos($metaExamType, 'neet') !== false)
                ? 'NEET'
                : (stripos($metaExamType, 'jee') !== false ? 'JEE' : strtoupper($metaExamType));
            $canonicalTargetExam = $metaTargetYear > 2000
                ? ($normalizedType . ' ' . $metaTargetYear)
                : $normalizedType;
        }
    }
}
if ($canonicalTargetExam === null || $canonicalTargetExam === '') {
    $canonicalTargetExam = get_user_meta($targetStudentId, 'cnm_target_exam', true) ?: null;
}

$dto = (object) [
    'studentId'        => $targetStudentId,
    'userName'         => $studentDisplayName,
    'mentorName'       => get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null,
    'targetExam'       => $canonicalTargetExam,
    'academicClass'    => get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: (get_user_meta($targetStudentId, 'cnm_class', true) ?: null),
    'entitledPrograms' => [
        'reconnect' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reconnect') : true,
        'reinforce' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reinforce') : true,
        'refocus'   => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : true,
        'rewire'    => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : true,
        'rise'      => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : true,
    ],
];
$dto->entitledCount = count(array_filter($dto->entitledPrograms));

// Live Streak & Level micro-pill hydration (read-only; safe fallback when the pulse service is unavailable)
$shellPulse = [
    'available'        => false,
    'streak_days'      => 0,
    'level'            => 1,
    'vibe_mode'        => 'flow',
    'unlockable_marks' => 0,
];
$pulseSnap = null;
$shellPulseClass = '\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService';
if ($targetStudentId > 0 && class_exists($shellPulseClass)) {
    try {
        $shellPulseService = new $shellPulseClass();
        if (method_exists($shellPulseService, 'getPulseSnapshot')) {
            $pulseSnap = $shellPulseService->getPulseSnapshot($targetStudentId);
        }
    } catch (\Throwable $shellPulseError) {
        $pulseSnap = null;
        if (function_exists('error_log')) {
            error_log('[CNM Shell Pulse] ' . $shellPulseError->getMessage());
        }
    }
}
if (is_array($pulseSnap)) {
    $shellXp = is_array($pulseSnap['xp_boost'] ?? null) ? $pulseSnap['xp_boost'] : [];
    $shellVibe = strtolower((string) ($pulseSnap['vibe_mode'] ?? 'flow'));
    $shellPulse = [
        'available'        => true,
        'streak_days'      => max(0, (int) ($shellXp['streak_days'] ?? 0)),
        'level'            => max(1, (int) ($shellXp['current_level'] ?? $shellXp['level'] ?? 1)),
        'vibe_mode'        => in_array($shellVibe, ['beast', 'flow', 'mvd'], true) ? $shellVibe : 'flow',
        'unlockable_marks' => max(0, (int) ($pulseSnap['unlockable_marks'] ?? 0)),
    ];

    $pulseDream = is_array($pulseSnap['dream_target'] ?? null) ? $pulseSnap['dream_target'] : [];
    if (!empty($canonicalTargetExam) && !empty($pulseDream) && (empty($rawDreamMeta) || !is_array($rawDreamMeta))) {
        $pdExamLabel = trim((string) ($pulseDream['exam_label'] ?? ''));
        $pdExamType = trim((string) ($pulseDream['exam_type'] ?? ''));
        $pdTargetYear = (int) ($pulseDream['target_year'] ?? 0);
        if ($pdExamLabel !== '') {
            $dto->targetExam = strtoupper($pdExamLabel);
        } elseif ($pdExamType !== '') {
            $pdNormType = (stripos($pdExamType, 'neet') !== false)
                ? 'NEET'
                : (stripos($pdExamType, 'jee') !== false ? 'JEE' : strtoupper($pdExamType));
            $dto->targetExam = $pdTargetYear > 2000
                ? ($pdNormType . ' ' . $pdTargetYear)
                : $pdNormType;
        }
    }
}
if (!empty($dto->targetExam)) {
    $upperExam = strtoupper(trim((string) $dto->targetExam));
    if (strpos($upperExam, 'NEET') !== false && strpos($upperExam, 'JEE') !== false) {
        $dto->targetExam = 'NEET 2027';
    }
}

$shellCurrentUserId = (int) get_current_user_id();
$shellUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
$shellRoles = ($shellUser && isset($shellUser->roles)) ? (array) $shellUser->roles : [];
$shellIsAdmin = current_user_can('manage_options');
$shellIsParentRole = !$shellIsAdmin && (
    in_array('parent', $shellRoles, true)
    || in_array('cnm_parent', $shellRoles, true)
    || current_user_can('cnm_view_parent_dashboard')
);
$shellIsReadOnly = !empty($isParentViewer)
    || !empty($isParentObserver)
    || $shellIsParentRole
    || ($shellCurrentUserId > 0 && $targetStudentId > 0 && $targetStudentId !== $shellCurrentUserId);
$shellIsDay1Streak = ((int) $shellPulse['streak_days'] === 0);
$shellStreakIsHot = $shellPulse['streak_days'] >= 3;
$shellPillLabel = $shellIsDay1Streak
    ? sprintf('Starter, Level %d — view progress', $shellPulse['level'])
    : sprintf(
        'Streak %d %s, Level %d — view progress',
        $shellPulse['streak_days'],
        $shellPulse['streak_days'] === 1 ? 'day' : 'days',
        $shellPulse['level']
    );
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$cnmTokensCssDisk = dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css';
$cnmTokensCssVer = is_file($cnmTokensCssDisk) ? (string) filemtime($cnmTokensCssDisk) : (string) $version;
$cnmTokensCssUrl = plugins_url('assets/css/cnm-design-tokens.css', $pluginMainFile);
$cnmUiPrimJsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js';
$cnmUiPrimJsVer = is_file($cnmUiPrimJsDisk) ? (string) filemtime($cnmUiPrimJsDisk) : (string) $version;
$cnmUiPrimJsUrl = plugins_url('assets/js/cnm-ui-primitives.js', $pluginMainFile);
$themeCssUrl = plugins_url('assets/css/refocus-theme.css', $pluginMainFile);
$reinforceCssUrl          = plugins_url('assets/css/reinforce.css', $pluginMainFile);
$rewireCssUrl             = plugins_url('assets/css/rewire.css', $pluginMainFile);
$riseCssUrl               = plugins_url('assets/css/rise.css', $pluginMainFile);
$katexCssUrl              = plugins_url('assets/vendor/katex/katex.min.css', $pluginMainFile);
$katexJsUrl               = plugins_url('assets/vendor/katex/katex.min.js', $pluginMainFile);
$katexAutoRenderJsUrl     = plugins_url('assets/vendor/katex/auto-render.min.js', $pluginMainFile);
$katexHelperJsUrl         = plugins_url('assets/js/cnm-math-render.js', $pluginMainFile);
$cnmUiLang                = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($targetStudentId) : 'en';
$cnmLangCfg               = function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($targetStudentId) : ['lang' => $cnmUiLang, 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
$cnmLangCfg['isLoggedIn'] = function_exists('is_user_logged_in') ? is_user_logged_in() : false;
$cnmI18nDictDisk          = dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js';
$cnmI18nDisk              = dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js';
$cnmI18nDictVer           = is_file($cnmI18nDictDisk) ? (string) filemtime($cnmI18nDictDisk) : (string) $version;
$cnmI18nVer               = is_file($cnmI18nDisk) ? (string) filemtime($cnmI18nDisk) : (string) $version;
$cnmI18nDictUrl           = plugins_url('assets/js/cnm-i18n-dict.js', $pluginMainFile);
$cnmI18nUrl               = plugins_url('assets/js/cnm-i18n.js', $pluginMainFile);
$cnmHtmlAttrs             = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($targetStudentId)
    : ('lang="' . esc_attr($cnmUiLang) . '" data-cnm-lang="' . esc_attr($cnmUiLang) . '"');
$cnmPrefsPayload          = function_exists('cnm_get_student_prefs_client_payload')
    ? cnm_get_student_prefs_client_payload($targetStudentId)
    : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => $targetStudentId];
$cnmSettingsCssDisk       = dirname(__DIR__, 2) . '/assets/css/student-settings.css';
$cnmSettingsCssVer        = is_file($cnmSettingsCssDisk) ? (string) filemtime($cnmSettingsCssDisk) : (string) $version;
$cnmSettingsCssUrl        = plugins_url('assets/css/student-settings.css', $pluginMainFile);
$cnmAccountCssDisk        = dirname(__DIR__, 2) . '/assets/css/student-account.css';
$cnmAccountCssVer         = is_file($cnmAccountCssDisk) ? (string) filemtime($cnmAccountCssDisk) : (string) $version;
$cnmAccountCssUrl         = plugins_url('assets/css/student-account.css', $pluginMainFile);
$cnmUpgradeCssDisk        = dirname(__DIR__, 2) . '/assets/css/student-upgrade.css';
$cnmUpgradeCssVer         = is_file($cnmUpgradeCssDisk) ? (string) filemtime($cnmUpgradeCssDisk) : (string) $version;
$cnmUpgradeCssUrl         = plugins_url('assets/css/student-upgrade.css', $pluginMainFile);
$cnmPrefsJsDisk           = dirname(__DIR__, 2) . '/assets/js/cnm-student-prefs.js';
$cnmPrefsJsVer            = is_file($cnmPrefsJsDisk) ? (string) filemtime($cnmPrefsJsDisk) : (string) $version;
$cnmPrefsJsUrl            = plugins_url('assets/js/cnm-student-prefs.js', $pluginMainFile);
$cnmAccountJsDisk         = dirname(__DIR__, 2) . '/assets/js/cnm-student-account.js';
$cnmAccountJsVer          = is_file($cnmAccountJsDisk) ? (string) filemtime($cnmAccountJsDisk) : (string) $version;
$cnmAccountJsUrl          = plugins_url('assets/js/cnm-student-account.js', $pluginMainFile);
$cnmTrialJsDisk           = dirname(__DIR__, 2) . '/assets/js/cnm-student-trial.js';
$cnmTrialJsVer            = is_file($cnmTrialJsDisk) ? (string) filemtime($cnmTrialJsDisk) : (string) $version;
$cnmTrialJsUrl            = plugins_url('assets/js/cnm-student-trial.js', $pluginMainFile);
$cnmOfflinePwaJsDisk      = dirname(__DIR__, 2) . '/assets/js/cnm-offline-pwa.js';
$cnmOfflinePwaJsVer       = is_file($cnmOfflinePwaJsDisk) ? (string) filemtime($cnmOfflinePwaJsDisk) : (string) $version;
$cnmOfflinePwaJsUrl       = plugins_url('assets/js/cnm-offline-pwa.js', $pluginMainFile);
?>
<!DOCTYPE html>
<html <?php echo $cnmHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#070E1B">
    <link rel="manifest" href="/manifest.webmanifest">
    <title><?php echo esc_html(isset($title) ? $title : 'CNM Exam Prep'); ?></title>
    <!-- Preload Local Variable Font -->
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <!-- Standalone SaaS Asset Isolation -->
    <link rel="stylesheet" href="<?php echo esc_url($cnmTokensCssUrl); ?>?ver=<?php echo esc_attr($cnmTokensCssVer); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($app_css_url); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmSettingsCssUrl); ?>?ver=<?php echo esc_attr($cnmSettingsCssVer); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmAccountCssUrl); ?>?ver=<?php echo esc_attr($cnmAccountCssVer); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmUpgradeCssUrl); ?>?ver=<?php echo esc_attr($cnmUpgradeCssVer); ?>">
    <?php if (function_exists('cnm_render_dual_mode_head_assets')) { echo cnm_render_dual_mode_head_assets($targetStudentId, (string) $version); } ?>
    <link rel="stylesheet" href="<?php echo esc_url($reinforceCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($rewireCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($riseCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <!-- Self-Hosted Offline-Safe KaTeX Typesetting Engine -->
    <link rel="stylesheet" href="<?php echo esc_url($katexCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        window.wpApiSettings.student_id = <?php echo (int) $targetStudentId; ?>;
        window.CNM_LANG_CONFIG = <?php echo wp_json_encode($cnmLangCfg); ?>;
        window.CNM_I18N_CONFIG = window.CNM_LANG_CONFIG;
        window.CNM_STUDENT_PREFS = <?php echo wp_json_encode($cnmPrefsPayload); ?>;
        window.CNM_SHELL_PULSE = <?php echo wp_json_encode([
            'available'       => (bool) $shellPulse['available'],
            'studentId'       => (int) $targetStudentId,
            'streakDays'      => (int) $shellPulse['streak_days'],
            'level'           => (int) $shellPulse['level'],
            'vibeMode'        => (string) $shellPulse['vibe_mode'],
            'unlockableMarks' => (int) $shellPulse['unlockable_marks'],
            'isReadOnly'      => (bool) $shellIsReadOnly,
        ]); ?>;
        window.CNM_PULSE_CONFIG = window.CNM_PULSE_CONFIG || <?php echo wp_json_encode([
            'restBase'        => esc_url_raw(rest_url('cnm-dashboard/v1')),
            'nonce'           => wp_create_nonce('wp_rest'),
            'isReadOnly'      => (bool) $shellIsReadOnly,
            'targetStudentId' => (int) $targetStudentId,
            'currentUserId'   => (int) $shellCurrentUserId,
        ]); ?>;
    </script>
    <?php if (!defined('CNM_UI_PRIMITIVES_RENDERED')) { define('CNM_UI_PRIMITIVES_RENDERED', true); ?>
    <script src="<?php echo esc_url($cnmUiPrimJsUrl); ?>?ver=<?php echo esc_attr($cnmUiPrimJsVer); ?>"></script>
    <?php } ?>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-app-wrapper">
        <!-- Sidebar Navigation -->
        <?php
        $inferredContext = 'dashboard';
        $activeTgt = (string) ($active_target ?? 'learn');
        if (in_array($activeTgt, ['courses', 'home', 'chapter_map', 'library', 'revisit', 'doubts'], true)) {
            $inferredContext = 'reconnect';
        } elseif (in_array($activeTgt, ['reinforce', 'reinforce_home', 'reinforce_map', 'drills', 'reassessments', 'resources', 'problem_workspace', 'reinforce_doubts'], true)) {
            $inferredContext = 'reinforce';
        } elseif (in_array($activeTgt, ['rewire', 'rewire_home', 'logs', 'contracts', 'reset'], true)) {
            $inferredContext = 'rewire';
        } elseif (in_array($activeTgt, ['rise', 'rise_home', 'rehearsal', 'analytics', 'autopsy', 'exam_plan'], true)) {
            $inferredContext = 'rise';
        }
        $sidebarContext = $context ?? $inferredContext;
        $mobActiveNav = 'today';
        if ($sidebarContext === 'reconnect') {
            $mobActiveNav = 'concepts';
        } elseif ($sidebarContext === 'reinforce') {
            $mobActiveNav = 'practice';
        } elseif ($sidebarContext === 'rise') {
            $mobActiveNav = 'rise';
        } elseif ($sidebarContext === 'refocus') {
            $mobActiveNav = 'deepwork';
        } elseif ($sidebarContext === 'rewire') {
            $mobActiveNav = 'mindset';
        }
        echo cnm_view('components/sidebar', [
            'dto'             => $dto,
            'active_target'   => $active_target ?? 'learn',
            'context'         => $sidebarContext,
            'course'          => $course ?? null,
            'chapter_map_url' => $chapter_map_url ?? null,
        ]);
        ?>

        <!-- Workspace Shell -->
        <div class="cnm-workspace">
            <!-- Top Navbar (Canonical Non-Overlapping Header) -->
            <header class="cnm-header-bar <?php echo ($sidebarContext === 'reconnect') ? 'cnm-header-reconnect' : ''; ?>" style="height: 56px; min-height: 56px; border-bottom: 1px solid #23354E; background: rgba(7, 14, 27, 0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); display: flex; align-items: center; justify-content: space-between; padding: 0 24px; position: sticky; top: 0; z-index: 100;">
                <div class="cnm-header-left" style="display: flex; align-items: center; gap: 14px; min-width: 0;">
                    <button id="menu" class="hamburger" type="button" aria-label="Toggle navigation" aria-controls="cnmSidebar" aria-expanded="false" style="min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; background: transparent; border: none; color: #BBC7D8; font-size: 20px; cursor: pointer;">☰</button>
                    <?php if ($sidebarContext === 'reconnect'): ?>
                        <div class="cnm-reconnect-mobile-brand" style="display: none; align-items: center; gap: 6px; font-weight: 800; font-size: 16px; flex-shrink: 0;">
                            <span style="color: #F4F7FC;">CNM</span>
                            <span style="color: #F2B84B;">RECONNECT</span>
                        </div>
                    <?php endif; ?>
                    <span id="breadcrumb" style="font-size: 13.5px; font-weight: 600; color: #BBC7D8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html($breadcrumb ?? 'Workspace / Learn'); ?></span>
                </div>
                <div class="header-right cnm-header-right" style="display: flex; align-items: center; gap: 12px; flex-shrink: 0;">
                    <button type="button" class="cnm-header-search-btn" id="cnmOpenCommandPalette" title="Search" aria-label="Search" style="display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; min-height: 44px; background: rgba(17, 26, 43, 0.85); border: 1px solid #23354E; border-radius: 8px; color: #8E9EB5; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.15s ease;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <span class="cnm-header-search-label">Search topics or tools...</span>
                    </button>
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>"
                       id="cnmShellStreakPill"
                       class="cnm-shell-streak-pill<?php echo $shellStreakIsHot ? ' is-hot' : ''; ?><?php echo (!$shellPulse['available'] || $shellIsDay1Streak) ? ' is-calibrating' : ''; ?>"
                       aria-label="<?php echo esc_attr($shellPillLabel); ?>"
                       title="<?php echo esc_attr($shellPillLabel); ?>"
                       style="min-height: 44px; border-radius: 8px; box-sizing: border-box;">
                        <span class="cnm-shell-streak-flame" aria-hidden="true"<?php echo $shellIsDay1Streak ? ' style="display: none;"' : ''; ?>>🔥</span>
                        <span class="cnm-shell-streak-days" id="cnmShellStreakDays"><?php echo $shellIsDay1Streak ? 'Starter' : esc_html((string) $shellPulse['streak_days'] . 'd'); ?></span>
                        <span class="cnm-shell-streak-sep" aria-hidden="true">·</span>
                        <span class="cnm-shell-streak-level" id="cnmShellStreakLevel">LVL <?php echo esc_html((string) $shellPulse['level']); ?></span>
                    </a>
                    <span class="sample cnm-header-target-tag" style="display: inline-flex; align-items: center; padding: 4px 10px; background: rgba(242, 184, 75, 0.12); border: 1px solid rgba(242, 184, 75, 0.3); border-radius: 6px; color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase;">
                        <?php echo esc_html($dto->targetExam ?: 'JEE'); ?>
                    </span>
                    <?php if (function_exists('cnm_render_mode_switcher_html')) { echo cnm_render_mode_switcher_html($targetStudentId, 'header'); } ?>
                    <?php if (function_exists('cnm_render_trial_header_pill_html')) { echo cnm_render_trial_header_pill_html($targetStudentId); } ?>
                    <?php if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmUiLang, 'header'); } ?>
                    <div class="cnm-header-dropdown" id="cnmHeaderProgramsDropdown">
                        <button type="button" class="cnm-header-programs-btn" id="cnmHeaderProgramsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderProgramsMenu" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; min-height: 44px; box-sizing: border-box; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.15s ease;">
                            <span>Programs</span>
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="cnm-header-dropdown-menu" id="cnmHeaderProgramsMenu" role="menu" hidden>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"><span>Learn</span><span class="cnm-header-dropdown-item-sub">RECONNECT</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"><span>Practice</span><span class="cnm-header-dropdown-item-sub">REINFORCE</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>"><span>Strategy</span><span class="cnm-header-dropdown-item-sub">REFOCUS</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"><span>Mindset</span><span class="cnm-header-dropdown-item-sub">REWIRE</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"><span>Exam Testing</span><span class="cnm-header-dropdown-item-sub">RISE</span></a>
                            <div class="cnm-header-dropdown-divider" role="separator"></div>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard#programs')); ?>"><span>All My Programs</span><span aria-hidden="true">&rarr;</span></a>
                        </div>
                    </div>
                    <div class="cnm-header-dropdown" id="cnmHeaderAccountDropdown">
                        <button type="button" class="cnm-header-account-btn" id="cnmHeaderAccountBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderAccountMenu" aria-label="Profile" title="Profile" style="display: inline-flex; align-items: center; gap: 7px; padding: 5px 12px; min-height: 44px; box-sizing: border-box; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; font-size: 13px; font-weight: 600; cursor: pointer; flex-shrink: 0; transition: all 0.15s ease;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span class="cnm-header-account-label">Profile</span>
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="cnm-header-dropdown-menu" id="cnmHeaderAccountMenu" role="menu" hidden>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile')); ?>"><span>My Profile &amp; Account</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span>My 5R Programs &amp; Receipts</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>"><span>Plans &amp; Pro Upgrade</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=overview#cnmAccountOnboardingCard')); ?>"><span>6-Step Onboarding Progress</span></a>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/settings')); ?>"><span>Settings &amp; Preferences</span></a>
                            <div class="cnm-header-dropdown-divider" role="separator"></div>
                            <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>"><span>Sign Out</span></a>
                        </div>
                    </div>
                    <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-header-logout-btn cnm-header-signout-btn" aria-label="Sign Out" title="Sign Out" style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; min-height: 44px; box-sizing: border-box; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 12.5px; font-weight: 600; text-decoration: none; transition: all 0.15s ease;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Sign Out</span>
                    </a>
                </div>
                <script>
                (function() {
                    'use strict';
                    var openClosers = [];
                    function closeAllDropdowns(exceptCloser) {
                        for (var i = 0; i < openClosers.length; i++) {
                            if (openClosers[i] !== exceptCloser) {
                                openClosers[i]();
                            }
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
                        btn.addEventListener('click', function(e) {
                            e.stopPropagation();
                            var willOpen = menu.hidden;
                            if (willOpen) {
                                closeAllDropdowns(closeMenu);
                            }
                            menu.hidden = !willOpen;
                            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                        });
                        menu.addEventListener('click', function(e) {
                            if (e.target && e.target.closest && e.target.closest('a')) { closeMenu(); }
                        });
                        document.addEventListener('click', function(e) {
                            if (!wrap.contains(e.target)) { closeMenu(); }
                        });
                        document.addEventListener('keydown', function(e) {
                            if (e.key === 'Escape' && !menu.hidden) { closeMenu(); btn.focus(); }
                        });
                    }
                    bindDropdown('cnmHeaderProgramsDropdown', 'cnmHeaderProgramsBtn', 'cnmHeaderProgramsMenu');
                    bindDropdown('cnmHeaderAccountDropdown', 'cnmHeaderAccountBtn', 'cnmHeaderAccountMenu');
                })();
                </script>
            </header>

            <!-- Main Content Area -->
            <main id="main-content" class="cnm-main-content" tabindex="-1">
                <div id="cnm-dashboard-root">
                    <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </main>
        </div>

        <!-- Mobile Bottom Navigation Bar (Gen-Z Thumb Zone) -->
        <nav class="cnm-mobile-bottom-nav" aria-label="Mobile Navigation" style="overflow-x: clip;">
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'today') ? 'active' : ''; ?>" aria-label="Today">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Today</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'concepts') ? 'active' : ''; ?>" aria-label="Concepts">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Concepts</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'practice') ? 'active' : ''; ?>" aria-label="Practice">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Practice</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'deepwork') ? 'active' : ''; ?>" aria-label="Deep Work">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Deep Work</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'mindset') ? 'active' : ''; ?>" aria-label="Mindset">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a8 8 0 0 0-8 8c0 3.31 2.02 6.16 4.9 7.37L9 22h6l.1-4.63C17.98 16.16 20 13.31 20 10a8 8 0 0 0-8-8z"/><line x1="9" y1="18" x2="15" y2="18"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Mindset</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-mob-nav-item <?php echo ($mobActiveNav === 'rise') ? 'active' : ''; ?>" aria-label="RISE Exam Rehearsal">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Mocks</span>
            </a>
        </nav>

        <!-- Universal Command Palette Component (handles command-palette.js internally) -->
        <?php
        if (!defined('CNM_COMMAND_PALETTE_RENDERED')) {
            define('CNM_COMMAND_PALETTE_RENDERED', true);
            echo cnm_view('components/command-palette', ['dto' => $dto]);
        }
        ?>
    </div>

    <!-- Scripts (KaTeX offline math typesetting + App bundle + Earned Micro-Celebrations) -->
    <?php
    $microRewardsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-micro-rewards.js';
    $microRewardsVer  = is_file($microRewardsDisk) ? (string) filemtime($microRewardsDisk) : (string) $version;
    ?>
    <script src="<?php echo esc_url($cnmI18nDictUrl); ?>?ver=<?php echo esc_attr($cnmI18nDictVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmI18nUrl); ?>?ver=<?php echo esc_attr($cnmI18nVer); ?>" defer></script>
    <?php if (function_exists('cnm_render_dual_mode_footer_assets')) { echo cnm_render_dual_mode_footer_assets($targetStudentId, (string) $version); } ?>
    <script src="<?php echo esc_url($cnmPrefsJsUrl); ?>?ver=<?php echo esc_attr($cnmPrefsJsVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmAccountJsUrl); ?>?ver=<?php echo esc_attr($cnmAccountJsVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmTrialJsUrl); ?>?ver=<?php echo esc_attr($cnmTrialJsVer); ?>" defer></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'cnm-micro-rewards.js', $app_js_url)); ?>?ver=<?php echo esc_attr($microRewardsVer); ?>" defer></script>
    <script src="<?php echo esc_url($katexJsUrl); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url($katexAutoRenderJsUrl); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url($katexHelperJsUrl); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url($app_js_url); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <?php if (!defined('CNM_OFFLINE_PWA_RENDERED')) { define('CNM_OFFLINE_PWA_RENDERED', true); ?>
    <script src="<?php echo esc_url($cnmOfflinePwaJsUrl); ?>?ver=<?php echo esc_attr($cnmOfflinePwaJsVer); ?>" defer></script>
    <?php } ?>
</body>
</html>
