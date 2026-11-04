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

$dto = (object) [
    'studentId'        => $targetStudentId,
    'userName'         => $studentDisplayName,
    'mentorName'       => get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null,
    'targetExam'       => get_user_meta($targetStudentId, 'cnm_target_exam', true) ?: null,
    'academicClass'    => get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: null,
    'entitledPrograms' => [
        'reconnect' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reconnect') : true,
        'reinforce' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reinforce') : true,
        'refocus'   => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : true,
        'rewire'    => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : true,
        'rise'      => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : true,
    ],
];
$dto->entitledCount = count(array_filter($dto->entitledPrograms));
$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$interFontUrl = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$themeCssUrl = plugins_url('assets/css/refocus-theme.css', $pluginMainFile);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html(isset($title) ? $title : 'CNM Student OS'); ?></title>
    <!-- Preload Local Variable Font -->
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <!-- Standalone SaaS Asset Isolation -->
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($app_css_url); ?>?ver=<?php echo esc_attr($version); ?>">
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        window.wpApiSettings.student_id = <?php echo (int) $targetStudentId; ?>;
    </script>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div class="cnm-app-wrapper">
        <!-- Sidebar Navigation -->
        <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => $active_target ?? 'learn']); ?>

        <!-- Workspace Shell -->
        <div class="cnm-workspace">
            <!-- Top Navbar -->
            <header>
                <button id="menu" aria-label="Toggle navigation">☰</button>
                <span id="breadcrumb"><?php echo esc_html($breadcrumb ?? 'Workspace / Learn'); ?></span>
                <div class="header-right">
                    <span class="sample">STUDENT OS · ACTIVE WORKSPACE</span>
                    <a href="/dashboard#profile-settings" class="btn text" style="font-size: 11px;">Account ↗</a>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="cnm-main-content">
                <div id="cnm-dashboard-root">
                    <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </main>
        </div>
    </div>

    <!-- Scripts -->
    <script src="<?php echo esc_url($app_js_url); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var menuBtn = document.getElementById('menu');
        if (menuBtn) {
            menuBtn.addEventListener('click', function() {
                document.body.classList.toggle('menu-open');
            });
        }
    });
    </script>
</body>
</html>
