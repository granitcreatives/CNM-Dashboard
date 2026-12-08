<?php
/**
 * Shared Partial: Once-Per-Request Student Shell Boot (i18n, Mode, Prefs, PWA, Student UX CSS)
 */
if (!defined('ABSPATH')) {
    return;
}

cnm_enqueue_print_style('css/cnm-student-ux.css', 'cnm-student-ux');

$bootStudentId = (int) ($targetStudentId ?? 0);

if (!defined('CNM_I18N_ASSETS_RENDERED')) {
    define('CNM_I18N_ASSETS_RENDERED', true);
    $cnmRfLangCfg = function_exists('cnm_get_lang_client_config')
        ? cnm_get_lang_client_config($bootStudentId)
        : ['lang' => 'en', 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
    $cnmRfLangCfg['isLoggedIn'] = function_exists('is_user_logged_in') ? is_user_logged_in() : false;
    $cnmRfPrefsPayload = function_exists('cnm_get_student_prefs_client_payload')
        ? cnm_get_student_prefs_client_payload($bootStudentId)
        : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => $bootStudentId];
    cnm_enqueue_print_style('css/student-upgrade.css', 'cnm-student-upgrade-css');
    if (function_exists('cnm_render_dual_mode_head_assets')) {
        echo cnm_render_dual_mode_head_assets($bootStudentId, '1.0.0');
    }
    ?>
    <script>
        (function(){
            var m = <?php echo wp_json_encode(function_exists('cnm_get_student_dashboard_mode') ? cnm_get_student_dashboard_mode($bootStudentId) : 'simple'); ?>;
            if (document.documentElement && !document.documentElement.getAttribute('data-cnm-mode')) {
                document.documentElement.setAttribute('data-cnm-mode', m);
            }
        })();
        window.CNM_LANG_CONFIG = window.CNM_LANG_CONFIG || <?php echo wp_json_encode($cnmRfLangCfg); ?>;
        window.CNM_I18N_CONFIG = window.CNM_I18N_CONFIG || window.CNM_LANG_CONFIG;
        window.CNM_STUDENT_PREFS = window.CNM_STUDENT_PREFS || <?php echo wp_json_encode($cnmRfPrefsPayload); ?>;
    </script>
    <?php
    cnm_enqueue_print_script('js/cnm-i18n.js', 'cnm-i18n', [], true);
    if (function_exists('cnm_render_dual_mode_footer_assets')) {
        echo cnm_render_dual_mode_footer_assets($bootStudentId, '1.0.0');
    }
    cnm_enqueue_print_script('js/cnm-student-prefs.js', 'cnm-student-prefs', [], true);
    cnm_enqueue_print_script('js/cnm-student-trial.js', 'cnm-student-trial', [], true);
}

if (!defined('CNM_OFFLINE_PWA_RENDERED')) {
    define('CNM_OFFLINE_PWA_RENDERED', true);
    cnm_print_manifest_link('/manifest.webmanifest');
    cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true);
}
