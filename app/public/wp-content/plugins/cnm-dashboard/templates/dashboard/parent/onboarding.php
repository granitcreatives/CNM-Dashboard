<?php
/**
 * Parent Portal: Friendly 0-Child Onboarding & Consent-Bound Link-Child Screen
 * Replaces the legacy 403 wp_die for parents who have 0 linked children.
 */
if (!defined('ABSPATH')) {
    exit;
}

$activeLang      = ($parent_lang ?? 'en') === 'hi' ? 'hi' : 'en';
$parentRestNonce = (string) ($rest_nonce ?? wp_create_nonce('wp_rest'));
$pendingRequests = is_array($pending_requests ?? null) ? $pending_requests : [];
$parentName      = ($parent_user && !empty($parent_user->display_name)) ? (string) $parent_user->display_name : 'Parent';

cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/refocus-zen.css', 'cnm-refocus-zen');
cnm_enqueue_print_style('css/parent-portal.css', 'cnm-parent-portal');
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
}

$parentJsCfg = [
    'nonce'          => $parentRestNonce,
    'activeChildId'  => 0,
    'parentLang'     => $activeLang,
    'parentBaseUrl'  => home_url('/parent'),
    'linkEndpoint'   => rest_url('cnm-dashboard/v1/parent/link-child'),
    'linkRequestUrl' => rest_url('cnm-dashboard/v1/parent/link-request'),
    'langUrl'        => rest_url('cnm-dashboard/v1/parent/preferences/lang'),
];
?>
<a href="#main-content" class="cnm-skip-link"><?php echo cnm_esc_t('Skip to main content', $activeLang); ?></a>
<main id="main-content" class="cnm-parent-onboard-stage" tabindex="-1">
    <div class="cnm-parent-onboard-topbar">
        <div>
            <span class="cnm-parent-digest-eyebrow"><?php echo cnm_esc_t('CNM PARENT PORTAL · ONBOARDING', $activeLang); ?></span>
            <h1 class="cnm-title-dashboard cnm-u-m-0"><?php echo cnm_esc_t('Welcome,', $activeLang); ?> <?php echo esc_html($parentName); ?></h1>
        </div>
        <div class="cnm-parent-toolbar-group">
            <?php if (function_exists('cnm_render_lang_toggle_html')) {
                echo cnm_render_lang_toggle_html($activeLang, 'header'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } ?>
            <button type="button" id="cnmParentThemeToggle" class="cnm-parent-action-btn" aria-pressed="false">
                <span id="cnmParentThemeLabel"><?php echo cnm_esc_t('Daylight Mode', $activeLang); ?></span>
            </button>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-parent-action-btn">
                <?php echo cnm_esc_t('Sign Out', $activeLang); ?>
            </a>
        </div>
    </div>

    <section class="cnm-parent-section-card" id="cnmParentOnboardingCard" aria-label="<?php echo cnm_esc_t('Link Your Child Account', $activeLang); ?>">
        <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Link Your Child in 2 Consent-Protected Steps', $activeLang); ?></h2>
        <p class="cnm-parent-section-sub">
            <?php echo cnm_esc_t('No student account is linked to your Parent Portal yet. Enter your child’s single-use Share Code below — your child will confirm approval in their Settings → Privacy ("Who can see my data") hub.', $activeLang); ?>
        </p>

        <form id="cnmOnboardLinkForm" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <div class="cnm-parent-form-grid">
                <div class="cnm-parent-form-field">
                    <label for="cnmOnboardShareCode" class="cnm-parent-form-label"><?php echo cnm_esc_t('Student Single-Use Share Code', $activeLang); ?></label>
                    <input type="text" id="cnmOnboardShareCode" name="parent_share_code" class="cnm-parent-input" required autocomplete="off" placeholder="CNM-XXXXXX" maxlength="64">
                </div>
                <div class="cnm-parent-form-field">
                    <label for="cnmOnboardRel" class="cnm-parent-form-label"><?php echo cnm_esc_t('Relationship', $activeLang); ?></label>
                    <select id="cnmOnboardRel" name="relationship_type" class="cnm-parent-input">
                        <option value="Parent"><?php echo cnm_esc_t('Parent', $activeLang); ?></option>
                        <option value="Mother"><?php echo cnm_esc_t('Mother', $activeLang); ?></option>
                        <option value="Father"><?php echo cnm_esc_t('Father', $activeLang); ?></option>
                        <option value="Guardian"><?php echo cnm_esc_t('Legal Guardian', $activeLang); ?></option>
                    </select>
                </div>
            </div>
            <div id="cnmOnboardLinkError" class="cnm-parent-modal-error" role="alert"></div>
            <div>
                <button type="submit" id="cnmBtnOnboardLinkSubmit" class="cnm-parent-action-btn is-gold">
                    <?php echo cnm_esc_t('Verify Code & Request Student Approval', $activeLang); ?> &rarr;
                </button>
            </div>
        </form>
    </section>

    <?php if (!empty($pendingRequests)): ?>
        <section class="cnm-parent-section-card" id="cnmParentPendingLinksCard" aria-label="<?php echo cnm_esc_t('Pending Link Requests', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Pending Student Approval Requests', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Once your child approves the request (and DPDP guardian consent is verified for minors), your full Parent Portal opens automatically.', $activeLang); ?></p>
            <?php foreach ($pendingRequests as $req): ?>
                <div class="cnm-parent-mobile-card cnm-u-mb-2">
                    <div class="cnm-parent-mobile-card-row">
                        <strong data-no-i18n="1"><?php echo esc_html((string) ($req['student_name'] ?: ('Student #' . (int) $req['student_id']))); ?></strong>
                        <span class="cnm-parent-badge-warning"><?php echo esc_html((string) ($req['status'] ?? 'pending_student_approval')); ?></span>
                    </div>
                    <span class="cnm-parent-muted"><?php echo esc_html((string) ($req['relationship_type'] ?? 'Parent')); ?> · Requested <?php echo esc_html((string) ($req['requested_at'] ?? '')); ?></span>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="cnm-parent-privacy-card" id="cnmParentMinorPrivacyCard" aria-label="<?php echo cnm_esc_t('Student Privacy Protection', $activeLang); ?>">
        <div>
            <span class="cnm-parent-privacy-eyebrow"><?php echo cnm_esc_t('DPDP Act 2023 & Minor Privacy', $activeLang); ?></span>
            <h2 class="cnm-parent-privacy-title"><?php echo cnm_esc_t('Consent-Bound & Transparent', $activeLang); ?></h2>
            <p class="cnm-parent-privacy-copy">
                <?php echo cnm_esc_t('Single-use share codes protect your child’s account. Personal REWIRE mindset journals remain strictly private to the student even after linking.', $activeLang); ?>
            </p>
        </div>
        <span class="cnm-parent-privacy-badge"><?php echo cnm_esc_t('REWIRE Private Space Protected', $activeLang); ?></span>
    </section>
</main>

<script type="application/json" id="cnmParentConfigJson"><?php echo wp_json_encode($parentJsCfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, false); ?>
<?php cnm_enqueue_print_script('js/parent-portal.js', 'cnm-parent-portal-js', [], true); ?>
