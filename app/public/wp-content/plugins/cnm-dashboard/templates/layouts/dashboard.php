<?php
/**
 * Layout: Master SaaS Dashboard Shell Frame
 * 
 * Directives:
 * - Guarantees app_css_url, app_js_url, and version fallbacks via AssetManager if omitted by calling controller.
 * - Prevents href="?ver=1.0.0" 404/MIME stylesheet parsing errors.
 */

if (empty($app_css_url)) {
    $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
    $app_css_url = $assets->getStyleUrl('css/app.css');
}
if (empty($app_js_url)) {
    $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
    $app_js_url = $assets->getScriptUrl('js/app.js');
}
if (empty($version)) {
    $version = cnm_config('app.version', '1.0.0');
}
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = plugins_url('assets/css/refocus-theme.css', $pluginMainFile);
$cnmLangStudentId = !empty($dto->studentId) ? (int) $dto->studentId : 0;
$cnmUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($cnmLangStudentId) : 'en';
$cnmLangCfg = function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($cnmLangStudentId) : ['lang' => $cnmUiLang, 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
$cnmI18nDictDisk = dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js';
$cnmI18nDisk = dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js';
$cnmI18nDictVer = is_file($cnmI18nDictDisk) ? (string) filemtime($cnmI18nDictDisk) : (string) $version;
$cnmI18nVer = is_file($cnmI18nDisk) ? (string) filemtime($cnmI18nDisk) : (string) $version;
$cnmI18nDictUrl = plugins_url('assets/js/cnm-i18n-dict.js', $pluginMainFile);
$cnmI18nUrl = plugins_url('assets/js/cnm-i18n.js', $pluginMainFile);
$cnmHtmlAttrs = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($cnmLangStudentId)
    : ('lang="' . esc_attr($cnmUiLang) . '" data-cnm-lang="' . esc_attr($cnmUiLang) . '"');
$cnmPrefsPayload = function_exists('cnm_get_student_prefs_client_payload')
    ? cnm_get_student_prefs_client_payload($cnmLangStudentId)
    : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => $cnmLangStudentId];
$cnmSettingsCssDisk = dirname(__DIR__, 2) . '/assets/css/student-settings.css';
$cnmSettingsCssVer = is_file($cnmSettingsCssDisk) ? (string) filemtime($cnmSettingsCssDisk) : (string) $version;
$cnmSettingsCssUrl = plugins_url('assets/css/student-settings.css', $pluginMainFile);
$cnmAccountCssDisk = dirname(__DIR__, 2) . '/assets/css/student-account.css';
$cnmAccountCssVer = is_file($cnmAccountCssDisk) ? (string) filemtime($cnmAccountCssDisk) : (string) $version;
$cnmAccountCssUrl = plugins_url('assets/css/student-account.css', $pluginMainFile);
$cnmPrefsJsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-student-prefs.js';
$cnmPrefsJsVer = is_file($cnmPrefsJsDisk) ? (string) filemtime($cnmPrefsJsDisk) : (string) $version;
$cnmPrefsJsUrl = plugins_url('assets/js/cnm-student-prefs.js', $pluginMainFile);
?>
<!DOCTYPE html>
<html <?php echo $cnmHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html(isset($title) ? $title : 'CNM Exam Prep'); ?></title>
    <!-- Preload Local Variable Font -->
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <!-- Standalone SaaS Asset Isolation -->
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($app_css_url); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmSettingsCssUrl); ?>?ver=<?php echo esc_attr($cnmSettingsCssVer); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmAccountCssUrl); ?>?ver=<?php echo esc_attr($cnmAccountCssVer); ?>">
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        <?php if (!empty($dto->studentId)): ?>
        window.wpApiSettings.student_id = <?php echo (int) $dto->studentId; ?>;
        <?php endif; ?>
        window.CNM_LANG_CONFIG = <?php echo wp_json_encode($cnmLangCfg); ?>;
        window.CNM_STUDENT_PREFS = <?php echo wp_json_encode($cnmPrefsPayload); ?>;
    </script>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div id="cnm-dashboard-root">
        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <script src="<?php echo esc_url($cnmI18nDictUrl); ?>?ver=<?php echo esc_attr($cnmI18nDictVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmI18nUrl); ?>?ver=<?php echo esc_attr($cnmI18nVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmPrefsJsUrl); ?>?ver=<?php echo esc_attr($cnmPrefsJsVer); ?>" defer></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'cnm-micro-rewards.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>" defer></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'universal-tool-framework.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'cnm-datetime-field.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'study-planner.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url($app_js_url); ?>?ver=<?php echo esc_attr($version); ?>"></script>
</body>
</html>
