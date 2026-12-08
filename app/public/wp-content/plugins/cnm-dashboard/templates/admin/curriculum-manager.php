<?php
/**
 * Admin Curriculum & Course Management Template (Decomposed Partial Architecture)
 *
 * @var array  $courses          Enriched list of courses with sections, lessons, and resources.
 * @var array  $students         List of registered students for progress inspection.
 * @var array  $taxonomy         Full academic taxonomy (subjects, topics, subtopics).
 * @var array  $publishedLessons Published lessons for concept/practice link dropdowns.
 * @var string $version          Asset version string.
 */

if (!defined('ABSPATH')) {
    exit;
}

include __DIR__ . '/partials/curriculum-inventory-prep.php';

$activeTab = 'curriculum';
include __DIR__ . '/nav-header.php';
$cnmMediaStatus = class_exists('\CNM\Dashboard\Services\Media\MediaProviderFactory')
    ? \CNM\Dashboard\Services\Media\MediaProviderFactory::getProviderStatus()
    : ['driver' => 'local_fixture', 'label' => 'Local Fixture MP4', 'cloud_ready' => false, 'fallback_active' => true, 'hls_enabled' => false];
cnm_enqueue_print_style('css/admin-curriculum.css', 'cnm-admin-curriculum');
?>

<div class="cnm-curriculum-admin-container">
    <div class="cnm-cur-page-header">
        <div class="cnm-cur-header-copy">
            <p class="cnm-cur-eyebrow">5R Academic Studio &middot; Five-Program LMS</p>
            <h1 class="cnm-cur-page-title">Curriculum &amp; Course Management</h1>
            <p class="cnm-cur-page-sub">Manage courses, chapters, lecture videos (.mp4 / Cloud HLS .m3u8), captions (.vtt), diagrams, formula charts, handbooks, approval workflows, and concept checks.</p>
            <div class="cnm-u-mt-2 cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-items-center">
                <span id="cnm-media-provider-status-pill"
                      class="cnm-media-status-pill <?php echo !empty($cnmMediaStatus['hls_enabled']) ? 'is-hls' : 'is-fallback'; ?>"
                      data-provider="<?php echo esc_attr($cnmMediaStatus['driver']); ?>"
                      data-hls-enabled="<?php echo !empty($cnmMediaStatus['hls_enabled']) ? '1' : '0'; ?>">
                    <span aria-hidden="true"><?php echo !empty($cnmMediaStatus['hls_enabled']) ? '&#9679;' : '&#9675;'; ?></span>
                    Media Delivery: <?php echo esc_html($cnmMediaStatus['label']); ?>
                    <?php if (!empty($cnmMediaStatus['fallback_active']) && $cnmMediaStatus['driver'] !== 'local_fixture'): ?>
                        (Local Fallback Active)
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <div class="cnm-cur-header-actions">
            <a href="<?php echo esc_url(site_url('/admin/batches')); ?>" class="cnm-cur-btn-secondary cnm-u-minh-44">
                Batches &amp; Timetables
            </a>
            <button type="button" class="cnm-cur-btn-secondary cnm-u-minh-44" id="cnm-btn-open-bulk-import">
                Bulk CSV / JSON Importer
            </button>
            <button type="button" class="cnm-cur-btn-secondary" id="cnm-btn-toggle-inspector">
                Student Inspector
            </button>
            <button type="button" class="cnm-cur-btn-primary" id="cnm-btn-open-create-course">
                + Create Course
            </button>
        </div>
    </div>

    <?php
    include __DIR__ . '/partials/curriculum-health-strip.php';
    include __DIR__ . '/partials/curriculum-pilot-readiness.php';
    include __DIR__ . '/partials/curriculum-modals-course-section.php';
    include __DIR__ . '/partials/curriculum-modals-lesson-checkpoint.php';
    include __DIR__ . '/partials/curriculum-chapter-uploader-modal.php';
    include __DIR__ . '/partials/curriculum-toolbar.php';
    include __DIR__ . '/partials/curriculum-lesson-row.php';
    include __DIR__ . '/partials/curriculum-course-tree.php';
    include __DIR__ . '/partials/curriculum-bulk-import-modal.php';
    ?>

    <div id="cnm-adm-toast" class="cnm-adm-toast" role="status" aria-live="polite"></div>
</div>

<div id="cnm-curriculum-bootstrap"
     hidden
     data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
     data-taxonomy="<?php echo esc_attr(wp_json_encode($taxonomy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
     data-published-lessons="<?php echo esc_attr(wp_json_encode($publishedLessons, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
     data-courses="<?php echo esc_attr(wp_json_encode($courses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"></div>

<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-curriculum.js', 'cnm-admin-curriculum');
    cnm_enqueue_print_script('js/admin-curriculum-workflow.js', 'cnm-admin-curriculum-workflow');
}
?>
