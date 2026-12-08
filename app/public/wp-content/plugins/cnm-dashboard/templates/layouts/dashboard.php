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
$cnmCurrentPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
$isAuthPage = !empty($isAuthPage) || (bool) preg_match('#^/(?:login|signup|register|forgot-password|reset-password)(?:/|$)#i', $cnmCurrentPath);
$cnmLangStudentId = !empty($dto->studentId) ? (int) $dto->studentId : 0;
$cnmUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($cnmLangStudentId) : 'en';
$cnmLangCfg = function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($cnmLangStudentId) : ['lang' => $cnmUiLang, 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
$cnmLangCfg['isLoggedIn'] = function_exists('is_user_logged_in') ? is_user_logged_in() : false;
$cnmHtmlAttrs = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($cnmLangStudentId)
    : ('lang="' . esc_attr($cnmUiLang) . '" data-cnm-lang="' . esc_attr($cnmUiLang) . '"');
$cnmPrefsPayload = function_exists('cnm_get_student_prefs_client_payload')
    ? cnm_get_student_prefs_client_payload($cnmLangStudentId)
    : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => $cnmLangStudentId];
?>
<!DOCTYPE html>
<html <?php echo $cnmHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#070E1B">
    <?php cnm_print_manifest_link('/manifest.webmanifest'); ?>
    <title><?php echo esc_html(isset($title) ? $title : 'CNM Exam Prep'); ?></title>
    <!-- Preload Local Variable Font -->
    <?php cnm_print_font_preload('fonts/inter/Inter-VariableFont_slnt,wght.woff2'); ?>
    <!-- Standalone SaaS Asset Isolation (AssetManifest + WordPress Enqueue) -->
    <?php
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme');
    cnm_enqueue_print_style(!empty($app_css_url) ? (string) $app_css_url : 'css/app.css', 'cnm-app-css');
    ?>
    <?php if (!$isAuthPage): ?>
    <?php
    cnm_enqueue_print_style('css/student-settings.css', 'cnm-student-settings-css');
    cnm_enqueue_print_style('css/student-account.css', 'cnm-student-account-css');
    cnm_enqueue_print_style('css/student-upgrade.css', 'cnm-student-upgrade-css');
    ?>
    <?php if (function_exists('cnm_render_dual_mode_head_assets')) { echo cnm_render_dual_mode_head_assets($cnmLangStudentId, (string) $version); } ?>
    <?php endif; ?>
    <?php
    $cnmWpApi = [
        'root'  => esc_url_raw(rest_url()),
        'nonce' => wp_create_nonce('wp_rest'),
    ];
    if (!empty($dto->studentId)) {
        $cnmWpApi['student_id'] = (int) $dto->studentId;
    }
    $cnmDashBoot = [
        'wpApiSettings' => $cnmWpApi,
        'langConfig'    => $cnmLangCfg,
    ];
    if (!$isAuthPage) {
        $cnmDashBoot['studentPrefs'] = $cnmPrefsPayload;
    }
    ?>
    <script id="cnmShellBootConfig" type="application/json"><?php echo wp_json_encode($cnmDashBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <?php cnm_enqueue_print_script('js/cnm-shell-boot.js', 'cnm-shell-boot', [], false, false); ?>
    <?php if (!defined('CNM_UI_PRIMITIVES_RENDERED')) { define('CNM_UI_PRIMITIVES_RENDERED', true); cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false); } ?>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div id="cnm-dashboard-root">
        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <?php cnm_enqueue_print_script('js/cnm-i18n.js', 'cnm-i18n', [], true); ?>
    <?php if (!$isAuthPage): ?>
    <?php if (function_exists('cnm_render_dual_mode_footer_assets')) { echo cnm_render_dual_mode_footer_assets($cnmLangStudentId, (string) $version); } ?>
    <?php
    cnm_enqueue_print_script('js/cnm-student-prefs.js', 'cnm-student-prefs', [], true);
    cnm_enqueue_print_script('js/cnm-student-trial.js', 'cnm-student-trial', [], true);
    cnm_enqueue_print_script('js/cnm-micro-rewards.js', 'cnm-micro-rewards', [], true);
    cnm_enqueue_print_script('js/universal-tool-framework.js', 'cnm-universal-tool-framework');
    cnm_enqueue_print_script('js/cnm-datetime-field.js', 'cnm-datetime-field');
    cnm_enqueue_print_script('js/study-planner.js', 'cnm-study-planner');
    cnm_enqueue_print_script(!empty($app_js_url) ? (string) $app_js_url : 'js/app.js', 'cnm-app-js');
    ?>
    <?php endif; ?>
    <?php if (!defined('CNM_OFFLINE_PWA_RENDERED')) { define('CNM_OFFLINE_PWA_RENDERED', true); cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true); } ?>
</body>
</html>
