<?php
/**
 * Layout: Master SaaS Dashboard Shell Frame
 * 
 * Directives:
 * - Guarantees app_css_url, app_js_url, and version fallbacks via AssetManager if omitted by calling controller.
 * - Prevents href="?ver=1.0.0" 404/MIME stylesheet parsing errors.
 */

if (empty($version)) {
    $version = cnm_config('app.version', '1.0.0');
}
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$cnmAssetUrl = static function (string $relPath, string $fallbackVer) use ($pluginMainFile): string {
    if (class_exists(\CNM\Dashboard\Services\Assets\AssetManifest::class)) {
        return \CNM\Dashboard\Services\Assets\AssetManifest::url($relPath, $fallbackVer);
    }
    $disk = dirname(__DIR__, 2) . '/assets/' . ltrim($relPath, '/');
    $ver = is_file($disk) ? (string) filemtime($disk) : $fallbackVer;
    return plugins_url('assets/' . ltrim($relPath, '/'), $pluginMainFile) . '?ver=' . rawurlencode($ver);
};
$useDefaultAppCss = empty($app_css_url) || str_ends_with((string) $app_css_url, '/assets/css/app.css');
$app_css_href = $useDefaultAppCss
    ? $cnmAssetUrl('css/app.css', (string) $version)
    : ((string) $app_css_url . '?ver=' . rawurlencode((string) $version));
$useDefaultAppJs = empty($app_js_url) || str_ends_with((string) $app_js_url, '/assets/js/app.js');
$app_js_href = $useDefaultAppJs
    ? $cnmAssetUrl('js/app.js', (string) $version)
    : ((string) $app_js_url . '?ver=' . rawurlencode((string) $version));
$cnmCurrentPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
$isAuthPage = !empty($isAuthPage) || (bool) preg_match('#^/(?:login|signup|register|forgot-password|reset-password)(?:/|$)#i', $cnmCurrentPath);
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$cnmTokensCssHref = $cnmAssetUrl('css/cnm-design-tokens.css', (string) $version);
$cnmUiPrimJsHref = $cnmAssetUrl('js/cnm-ui-primitives.js', (string) $version);
$themeCssHref = $cnmAssetUrl('css/refocus-theme.css', (string) $version);
$cnmLangStudentId = !empty($dto->studentId) ? (int) $dto->studentId : 0;
$cnmUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($cnmLangStudentId) : 'en';
$cnmLangCfg = function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($cnmLangStudentId) : ['lang' => $cnmUiLang, 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
$cnmLangCfg['isLoggedIn'] = function_exists('is_user_logged_in') ? is_user_logged_in() : false;
$cnmI18nDictHref = $cnmAssetUrl('js/cnm-i18n-dict.js', (string) $version);
$cnmI18nHref = $cnmAssetUrl('js/cnm-i18n.js', (string) $version);
$cnmHtmlAttrs = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($cnmLangStudentId)
    : ('lang="' . esc_attr($cnmUiLang) . '" data-cnm-lang="' . esc_attr($cnmUiLang) . '"');
$cnmPrefsPayload = function_exists('cnm_get_student_prefs_client_payload')
    ? cnm_get_student_prefs_client_payload($cnmLangStudentId)
    : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => $cnmLangStudentId];
$cnmSettingsCssHref = $cnmAssetUrl('css/student-settings.css', (string) $version);
$cnmAccountCssHref = $cnmAssetUrl('css/student-account.css', (string) $version);
$cnmUpgradeCssHref = $cnmAssetUrl('css/student-upgrade.css', (string) $version);
$cnmPrefsJsHref = $cnmAssetUrl('js/cnm-student-prefs.js', (string) $version);
$cnmTrialJsHref = $cnmAssetUrl('js/cnm-student-trial.js', (string) $version);
$cnmMicroRewardsJsHref = $cnmAssetUrl('js/cnm-micro-rewards.js', (string) $version);
$cnmUniversalToolJsHref = $cnmAssetUrl('js/universal-tool-framework.js', (string) $version);
$cnmDatetimeJsHref = $cnmAssetUrl('js/cnm-datetime-field.js', (string) $version);
$cnmStudyPlannerJsHref = $cnmAssetUrl('js/study-planner.js', (string) $version);
$cnmOfflinePwaJsHref = $cnmAssetUrl('js/cnm-offline-pwa.js', (string) $version);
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
    <link rel="stylesheet" href="<?php echo esc_url($cnmTokensCssHref); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($themeCssHref); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($app_css_href); ?>">
    <?php if (!$isAuthPage): ?>
    <link rel="stylesheet" href="<?php echo esc_url($cnmSettingsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmAccountCssHref); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($cnmUpgradeCssHref); ?>">
    <?php if (function_exists('cnm_render_dual_mode_head_assets')) { echo cnm_render_dual_mode_head_assets($cnmLangStudentId, (string) $version); } ?>
    <?php endif; ?>
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        <?php if (!empty($dto->studentId)): ?>
        window.wpApiSettings.student_id = <?php echo (int) $dto->studentId; ?>;
        <?php endif; ?>
        window.CNM_LANG_CONFIG = <?php echo wp_json_encode($cnmLangCfg); ?>;
        window.CNM_I18N_CONFIG = window.CNM_LANG_CONFIG;
        <?php if (!$isAuthPage): ?>
        window.CNM_STUDENT_PREFS = <?php echo wp_json_encode($cnmPrefsPayload); ?>;
        <?php endif; ?>
    </script>
    <?php if (!defined('CNM_UI_PRIMITIVES_RENDERED')) { define('CNM_UI_PRIMITIVES_RENDERED', true); ?>
    <script src="<?php echo esc_url($cnmUiPrimJsHref); ?>"></script>
    <?php } ?>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div id="cnm-dashboard-root">
        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <script src="<?php echo esc_url($cnmI18nDictHref); ?>" defer></script>
    <script src="<?php echo esc_url($cnmI18nHref); ?>" defer></script>
    <?php if (!$isAuthPage): ?>
    <?php if (function_exists('cnm_render_dual_mode_footer_assets')) { echo cnm_render_dual_mode_footer_assets($cnmLangStudentId, (string) $version); } ?>
    <script src="<?php echo esc_url($cnmPrefsJsHref); ?>" defer></script>
    <script src="<?php echo esc_url($cnmTrialJsHref); ?>" defer></script>
    <script src="<?php echo esc_url($cnmMicroRewardsJsHref); ?>" defer></script>
    <script src="<?php echo esc_url($cnmUniversalToolJsHref); ?>"></script>
    <script src="<?php echo esc_url($cnmDatetimeJsHref); ?>"></script>
    <script src="<?php echo esc_url($cnmStudyPlannerJsHref); ?>"></script>
    <script src="<?php echo esc_url($app_js_href); ?>"></script>
    <?php endif; ?>
    <?php if (!defined('CNM_OFFLINE_PWA_RENDERED')) { define('CNM_OFFLINE_PWA_RENDERED', true); ?>
    <script src="<?php echo esc_url($cnmOfflinePwaJsHref); ?>" defer></script>
    <?php } ?>
</body>
</html>
