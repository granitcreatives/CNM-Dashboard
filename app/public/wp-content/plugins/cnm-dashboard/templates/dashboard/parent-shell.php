<?php
/**
 * CNM Parent Portal v2 — Modular Orchestrator Shell
 *
 * Cleanly decomposed into <= 400-line partials under `templates/dashboard/parent/partials/`,
 * external tokenized CSS (`assets/css/parent-portal.css` -> `assets/dist/`), and external JS
 * (`assets/js/parent-portal.js` -> `assets/dist/`). Zero raw SQL, zero inline JS/CSS.
 */
if (!defined('ABSPATH')) {
    exit;
}

$activeChildId  = (int) ($active_child_id ?? ($dto->studentId ?? 0));
$linkedChildren = is_array($linked_children ?? null) ? $linked_children : [];
if (empty($linkedChildren) && $activeChildId > 0) {
    $linkedChildren = [[
        'student_id'        => $activeChildId,
        'display_name'      => (string) ($dto->userName ?? 'Student'),
        'target_exam'       => (string) (get_user_meta($activeChildId, 'cnm_target_exam', true) ?: 'General Curriculum'),
        'relationship_type' => 'Parent',
    ]];
}

$parentSummary         = is_array($parent_summary ?? null) ? $parent_summary : [];
$parentPayload         = is_array($parent_payload ?? null) ? $parent_payload : [];
$weeklyFocusMinutes    = (int) ($parentSummary['weekly_focus_minutes'] ?? 0);
$weeklyFocusSessions   = (int) ($parentSummary['weekly_focus_sessions'] ?? 0);
$completedMissionsWeek = (int) ($parentSummary['completed_missions_week'] ?? 0);
$recentTestsCount      = (int) ($parentSummary['recent_tests_count'] ?? count($test_history ?? []));
$latestTest            = is_array($parentSummary['latest_test'] ?? null) ? $parentSummary['latest_test'] : null;
$planStatus            = is_array($parentSummary['plan_status'] ?? null) ? $parentSummary['plan_status'] : [
    'tier_label'     => 'Active Workspace',
    'expiry_display' => 'Manage child plan anytime',
    'needs_upgrade'  => true,
    'active_products'=> [],
];
$weekStartDate    = (string) ($parentSummary['week_start_date'] ?? date('Y-m-d', strtotime('monday this week')));
$targetExam       = (string) (get_user_meta($activeChildId, 'cnm_target_exam', true) ?: 'JEE / NEET Core');
$checkoutChildUrl = home_url('/checkout?student_id=' . $activeChildId);
$weeklyPlannerUrl = home_url('/dashboard/refocus/weekly-planner?student_id=' . $activeChildId);
$progressWinsUrl  = home_url('/dashboard/refocus/progress-wins?student_id=' . $activeChildId);
$mockAutopsyUrl   = home_url('/dashboard/refocus/mock-autopsy?student_id=' . $activeChildId);
$parentRestNonce  = (string) ($rest_nonce ?? wp_create_nonce('wp_rest'));
$activeLang       = ($parent_lang ?? 'en') === 'hi' ? 'hi' : 'en';

cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
cnm_enqueue_print_style('css/parent-portal.css', 'cnm-parent-portal');
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
}

$parentJsCfg = [
    'nonce'          => $parentRestNonce,
    'activeChildId'  => $activeChildId,
    'parentLang'     => $activeLang,
    'parentBaseUrl'  => home_url('/parent'),
    'linkEndpoint'   => rest_url('cnm-dashboard/v1/parent/link-child'),
    'linkRequestUrl' => rest_url('cnm-dashboard/v1/parent/link-request'),
    'unlinkUrl'      => rest_url('cnm-dashboard/v1/parent/unlink-child'),
    'callbackUrl'    => rest_url('cnm-dashboard/v1/parent/callback-request'),
    'ptmUrl'         => rest_url('cnm-dashboard/v1/parent/ptm-booking'),
    'notifPrefsUrl'  => rest_url('cnm-dashboard/v1/parent/notification-prefs'),
    'langUrl'        => rest_url('cnm-dashboard/v1/parent/preferences/lang'),
    'digestRunUrl'   => rest_url('cnm-dashboard/v1/parent/digest/run'),
];
?>
<a href="#main-content" class="cnm-skip-link"><?php echo esc_html(cnm_t('Skip to main content', $activeLang)); ?></a>
<div class="cnm-app-wrapper cnm-parent-exec-shell" data-parent-lang="<?php echo esc_attr($activeLang); ?>">
    <?php include __DIR__ . '/parent/partials/header-and-nav.php'; ?>

    <div class="cnm-workspace">
        <header class="cnm-navbar">
            <div class="cnm-navbar-left cnm-parent-toolbar-group">
                <button type="button" class="cnm-mobile-toggle" id="mobileToggle" aria-label="<?php echo esc_attr(cnm_t('Toggle navigation', $activeLang)); ?>">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>

                <div class="cnm-parent-child-controls">
                    <label for="cnmParentChildSwitcher" class="sr-only"><?php echo esc_html(cnm_t('Select Child', $activeLang)); ?></label>
                    <select id="cnmParentChildSwitcher" class="cnm-parent-child-select" aria-label="<?php echo esc_attr(cnm_t('Switch active child', $activeLang)); ?>">
                        <?php foreach ($linkedChildren as $child): ?>
                            <option value="<?php echo (int) $child['student_id']; ?>" <?php selected((int) $child['student_id'], $activeChildId); ?>>
                                <?php echo esc_html((string) $child['display_name'] . ' · ' . ($child['target_exam'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="cnmBtnOpenLinkChildModal" class="cnm-parent-action-btn">
                        <?php echo esc_html(cnm_t('+ Link Another Child', $activeLang)); ?>
                    </button>
                </div>
            </div>

            <div class="cnm-navbar-right cnm-parent-toolbar-group">
                <?php if (function_exists('cnm_render_lang_toggle_html')) {
                    echo cnm_render_lang_toggle_html($activeLang, 'header'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>

                <button type="button" id="cnmParentThemeToggle" class="cnm-parent-action-btn" aria-pressed="false">
                    <span id="cnmParentThemeLabel"><?php echo cnm_esc_t('Daylight Mode', $activeLang); ?></span>
                </button>

                <button type="button" id="cnmBtnPrintParentDigest" class="cnm-parent-action-btn">
                    <?php echo cnm_esc_t('Print Weekly Digest', $activeLang); ?>
                </button>

                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr((string) $dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name" data-no-i18n="1"><?php echo esc_html((string) $dto->userName); ?></span>
                        <span class="cnm-profile-exam">Target: <?php echo esc_html($targetExam); ?></span>
                    </div>
                </div>

                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-parent-action-btn" aria-label="<?php echo esc_attr(cnm_t('Sign Out', $activeLang)); ?>">
                    <?php echo esc_html(cnm_t('Sign Out', $activeLang)); ?>
                </a>
            </div>
        </header>

        <main id="main-content" class="cnm-main-content" tabindex="-1">
            <div class="cnm-parent-header-row">
                <div>
                    <p class="cnm-parent-digest-eyebrow">
                        <?php echo esc_html(cnm_t('Weekly Parent Digest', $activeLang)); ?> &middot; <?php echo esc_html(date('d M Y', strtotime($weekStartDate))); ?>
                    </p>
                    <h1 class="cnm-title-dashboard cnm-u-m-0" id="pageTitle">
                        <?php echo esc_html((string) $dto->userName); ?> &mdash; <?php echo esc_html(cnm_t('Parent Overview', $activeLang)); ?>
                    </h1>
                </div>
                <div class="cnm-parent-toolbar-group cnm-parent-no-print">
                    <a href="<?php echo esc_url($checkoutChildUrl); ?>" id="cnmParentRenewUpgradeCta" class="cnm-parent-action-btn is-gold">
                        <?php echo esc_html(cnm_t('Renew / Upgrade for', $activeLang)); ?> <?php echo esc_html((string) $dto->userName); ?> &rarr;
                    </a>
                </div>
            </div>

            <?php include __DIR__ . '/parent/partials/overview-verdict.php'; ?>
            <?php include __DIR__ . '/parent/partials/academic-logs.php'; ?>
            <?php include __DIR__ . '/parent/partials/actions-ptm-comms.php'; ?>
            <?php include __DIR__ . '/parent/partials/billing-invoices.php'; ?>
        </main>
    </div>
</div>

<?php include __DIR__ . '/parent/partials/link-child-modal.php'; ?>
<?php include __DIR__ . '/parent/partials/mobile-bottom-nav.php'; ?>

<script type="application/json" id="cnmParentConfigJson"><?php echo wp_json_encode($parentJsCfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, false); ?>
<?php cnm_enqueue_print_script('js/parent-portal.js', 'cnm-parent-portal-js', [], true); ?>
