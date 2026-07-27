<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html(isset($title) ? $title : 'CNM Student OS'); ?></title>
    <!-- Standalone SaaS Asset Isolation -->
    <link rel="stylesheet" href="<?php echo esc_url($app_css_url); ?>?ver=<?php echo esc_attr($version); ?>">
    <!-- Inter Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body class="cnm-dashboard-theme">
    <div id="cnm-dashboard-root">
        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <script src="<?php echo esc_url(str_replace('app.js', 'universal-tool-framework.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'cnm-datetime-field.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url(str_replace('app.js', 'study-planner.js', $app_js_url)); ?>?ver=<?php echo esc_attr($version); ?>"></script>
    <script src="<?php echo esc_url($app_js_url); ?>?ver=<?php echo esc_attr($version); ?>"></script>
</body>
</html>
