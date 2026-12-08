<?php
/**
 * RECONNECT 7-Tab Authoring Studio Admin Template
 *
 * Decomposed into partials under `templates/admin/partials/` with externalized
 * `assets/js/admin-modules.js` and `assets/css/admin-modules.css`.
 *
 * @var array  $tree
 * @var array  $taxonomy
 * @var array  $activeLesson
 * @var string $title
 */

if (!defined('ABSPATH')) {
    exit;
}

$version = function_exists('cnm_config') ? cnm_config('app.version', '1.1.0') : '1.1.0';
$currentLessonId = isset($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : (isset($activeLesson['id']) ? (int) $activeLesson['id'] : 0);

if ($currentLessonId <= 0 && !empty($tree)) {
    foreach ($tree as $cCandidate) {
        if (!empty($cCandidate['is_fixture_like'])) {
            continue;
        }
        foreach (($cCandidate['sections'] ?? []) as $sCandidate) {
            if (!empty($sCandidate['lessons'][0]['id'])) {
                $currentLessonId = (int) $sCandidate['lessons'][0]['id'];
                break 2;
            }
        }
    }
    if ($currentLessonId <= 0) {
        foreach ($tree as $cCandidate) {
            foreach (($cCandidate['sections'] ?? []) as $sCandidate) {
                if (!empty($sCandidate['lessons'][0]['id'])) {
                    $currentLessonId = (int) $sCandidate['lessons'][0]['id'];
                    break 2;
                }
            }
        }
    }
}

$realCoursesCount = 0;
$fixtureCoursesCount = 0;
$activeLessonIsFixture = false;
$initialCourseTitle = 'RECONNECT Course';
$initialSectionTitle = 'Chapter';
$initialLessonTitle = 'Select a lesson';

foreach (($tree ?? []) as $cItem) {
    $isFix = !empty($cItem['is_fixture_like']);
    if ($isFix) {
        $fixtureCoursesCount++;
    } else {
        $realCoursesCount++;
    }
    foreach (($cItem['sections'] ?? []) as $sItem) {
        foreach (($sItem['lessons'] ?? []) as $lItem) {
            if ((int) ($lItem['id'] ?? 0) === $currentLessonId) {
                $activeLessonIsFixture = $isFix;
                $initialCourseTitle = (string) ($cItem['title'] ?? 'RECONNECT Course');
                $initialSectionTitle = (string) ($sItem['title'] ?? 'Chapter');
                $initialLessonTitle = (string) ($lItem['title'] ?? 'Lesson');
            }
        }
    }
}

$partialsDir = dirname(__DIR__) . '/partials';
$restRoot = function_exists('rest_url') ? esc_url_raw(rest_url()) : '/wp-json/';
$restNonce = function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'RECONNECT — 7-Tab Authoring Studio'); ?></title>
    <?php
    if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
        cnm_enqueue_print_style('css/refocus-theme.css', 'cnm-refocus-theme');
        cnm_enqueue_print_style('css/reconnect-authoring.css', 'cnm-reconnect-authoring');
        cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
    }
    ?>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div class="cnm-authoring-container">
        <header class="cnm-authoring-header">
            <div class="cnm-authoring-header-left">
                <div class="cnm-auth-breadcrumb-row">
                    <a href="<?php echo esc_url(site_url('/admin')); ?>" class="cnm-auth-breadcrumb-link">
                        &larr; Admin Flight Deck
                    </a>
                    <span>/</span>
                    <a href="<?php echo esc_url(site_url('/admin/courses')); ?>" class="cnm-auth-breadcrumb-link" id="btnBackToCurriculumMatrix">
                        Curriculum Matrix (<?php echo (int) $realCoursesCount; ?> Real RECONNECT Courses)
                    </a>
                    <span>/</span>
                    <span class="cnm-u-text-gold cnm-u-font-bold">7-Tab Authoring Studio</span>
                </div>
                <h1>
                    <span>RECONNECT Authoring Pipeline</span>
                    <span id="lessonStatusBadge" class="cnm-authoring-badge badge-draft">Draft</span>
                </h1>
                <p class="cnm-u-m-0 cnm-u-color-muted cnm-fs-md">
                    Curriculum engineering: First-principles concept lessons, interactive PEE specs, formula conditions, and canonical practice linking.
                </p>
            </div>
            <div class="cnm-authoring-header-actions">
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn-secondary" id="btnReturnToPlayer">
                    &larr; View Student OS
                </a>
                <button type="button" class="cnm-btn-secondary" id="btnTogglePreview">
                    Toggle Student Preview
                </button>
                <button type="button" class="cnm-btn-secondary cnm-u-hidden" id="btnUnpublishLesson">
                    Revert to Draft
                </button>
                <button type="button" class="cnm-btn-gold" id="btnPublishLesson">
                    Publish Lesson
                </button>
            </div>
        </header>

        <div class="cnm-authoring-grid">
            <?php include $partialsDir . '/authoring-sidebar.php'; ?>
            <main class="cnm-authoring-main">
                <?php
                include $partialsDir . '/authoring-tabs-core-media.php';
                include $partialsDir . '/authoring-tabs-content-preview.php';
                ?>
            </main>
        </div>
    </div>

    <div id="cnm-authoring-bootstrap"
         hidden
         data-rest-root="<?php echo esc_attr($restRoot); ?>"
         data-rest-nonce="<?php echo esc_attr($restNonce); ?>"
         data-current-lesson-id="<?php echo (int) $currentLessonId; ?>"></div>
    <?php
    if (function_exists('cnm_enqueue_print_script')) {
        cnm_enqueue_print_script('js/admin-modules.js', 'cnm-admin-modules');
    }
    ?>
</body>
</html>
