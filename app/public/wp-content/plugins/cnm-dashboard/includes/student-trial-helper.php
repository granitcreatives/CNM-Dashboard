<?php
declare(strict_types=1);

/**
 * Global Student Free Trial & Pro Upgrade Helper Functions
 *
 * Provides view and shell helpers for trial status, subtool tier evaluation,
 * header countdown pill, and in-shell Pro upgrade gate cards.
 *
 * Strictly ZERO database mutations on GET requests.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get trial status data for a given student (defaults to current user).
 * Strictly zero database writes on GET.
 *
 * @param int $studentId
 * @return array{
 *     state: string,
 *     can_start_trial: bool,
 *     days_remaining: int,
 *     hours_remaining: int,
 *     started_at_utc: ?string,
 *     expires_at_utc: ?string,
 *     converted_at_utc: ?string,
 *     converted_order_no: ?string
 * }
 */
function cnm_get_student_trial_status(int $studentId = 0): array {
    if ($studentId <= 0) {
        $studentId = get_current_user_id();
    }

    if ($studentId <= 0) {
        return [
            'state'              => 'eligible',
            'can_start_trial'    => false,
            'days_remaining'     => 7,
            'hours_remaining'    => 168,
            'started_at_utc'     => null,
            'expires_at_utc'     => null,
            'converted_at_utc'   => null,
            'converted_order_no' => null,
        ];
    }

    if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)) {
        return \CNM\Dashboard\Services\Commerce\StudentTrialService::getTrialStatus($studentId);
    }

    return [
        'state'              => 'eligible',
        'can_start_trial'    => true,
        'days_remaining'     => 7,
        'hours_remaining'    => 168,
        'started_at_utc'     => null,
        'expires_at_utc'     => null,
        'converted_at_utc'   => null,
        'converted_order_no' => null,
    ];
}

/**
 * Evaluate student access tier for a specific subtool.
 *
 * @param int $studentId
 * @param string $programCode
 * @param string $subtoolKey
 * @param bool $isWrite
 * @return array{
 *     allowed: bool,
 *     tier: string,
 *     is_read_only: bool,
 *     can_start_trial: bool,
 *     trial_days_remaining: int,
 *     recommended_offer_code: string,
 *     bundle_offer_code: string,
 *     error_code?: string
 * }
 */
function cnm_evaluate_subtool_access(int $studentId, string $programCode, string $subtoolKey, bool $isWrite = false): array {
    if ($studentId <= 0) {
        $studentId = get_current_user_id();
    }

    if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)) {
        return \CNM\Dashboard\Services\Commerce\StudentTrialService::evaluateSubtoolAccess($studentId, $programCode, $subtoolKey, $isWrite);
    }

    return [
        'allowed'                => false,
        'tier'                   => 'pro_locked',
        'is_read_only'           => false,
        'can_start_trial'        => true,
        'trial_days_remaining'   => 0,
        'recommended_offer_code' => strtolower($programCode) . '_full',
        'bundle_offer_code'      => 'full_cnm_pro',
        'error_code'             => 'entitlement_required',
    ];
}

/**
 * Render compact header pill linking to /dashboard/upgrade.
 *
 * @param int $studentId
 * @return string HTML
 */
function cnm_render_trial_header_pill_html(int $studentId = 0): string {
    if ($studentId <= 0) {
        $studentId = get_current_user_id();
    }
    if ($studentId <= 0) {
        return '';
    }

    $trial = cnm_get_student_trial_status($studentId);
    $state = $trial['state'] ?? 'eligible';

    // If student already has full CNM umbrella access or all 5 programs active, hide trial pill
    if ($state === 'pro_full') {
        return '';
    }

    $upgradeUrl = esc_url(site_url('/dashboard/upgrade'));

    if ($state === 'active') {
        $days = (int) ($trial['days_remaining'] ?? 0);
        $daysText = $days <= 1 ? '1d left' : "{$days}d left";
        return sprintf(
            '<a href="%s" id="cnmHeaderTrialPill" class="cnm-header-trial-pill cnm-trial-pill--active" title="%s">'
            . '<span class="cnm-trial-pill__dot"></span>'
            . '<span class="cnm-trial-pill__text">Trial · %s</span>'
            . '<span class="cnm-trial-pill__action">Upgrade →</span>'
            . '</a>',
            $upgradeUrl,
            esc_attr__('7-Day Free Trial Active · Click to View Plans', 'cnm-dashboard'),
            esc_html($daysText)
        );
    }

    if ($state === 'expired') {
        return sprintf(
            '<a href="%s" id="cnmHeaderTrialPill" class="cnm-header-trial-pill cnm-trial-pill--expired" title="%s">'
            . '<span class="cnm-trial-pill__text">%s</span>'
            . '</a>',
            $upgradeUrl,
            esc_attr__('Trial Expired · Upgrade to Pro', 'cnm-dashboard'),
            esc_html__('Upgrade to Pro', 'cnm-dashboard')
        );
    }

    // Default: 'eligible'
    return sprintf(
        '<a href="%s" id="cnmHeaderTrialPill" class="cnm-header-trial-pill cnm-trial-pill--eligible" title="%s">'
        . '<span class="cnm-trial-pill__text">%s</span>'
        . '</a>',
        $upgradeUrl,
        esc_attr__('Start 7-Day Free Trial', 'cnm-dashboard'),
        esc_html__('7-Day Free Trial', 'cnm-dashboard')
    );
}

/**
 * Render reusable in-shell Pro Upgrade Gate card HTML.
 * Fallback preserves legacy error messages for tests expecting specific substrings.
 *
 * @param array $opts
 * @return string HTML
 */
function cnm_render_pro_upgrade_gate_html(array $opts = []): string {
    $componentFile = dirname(__DIR__) . '/templates/components/pro-upgrade-card.php';
    if (file_exists($componentFile)) {
        $renderGateComponent = static function (string $__file, array $opts): string {
            ob_start();
            include $__file;
            return (string) ob_get_clean();
        };
        return $renderGateComponent($componentFile, $opts);
    }

    $title = !empty($opts['title']) ? (string) $opts['title'] : 'Pro Upgrade Required';
    $message = !empty($opts['message']) ? (string) $opts['message'] : ($opts['legacy_error_message'] ?? 'Active program entitlement is required to access this feature.');
    $program = !empty($opts['program']) ? strtoupper((string) $opts['program']) : 'PRO';
    $offerCode = !empty($opts['offer_code']) ? (string) $opts['offer_code'] : 'full_cnm_pro';
    $canStartTrial = !empty($opts['can_start_trial']);
    $checkoutUrl = esc_url(site_url('/checkout?offer=' . rawurlencode($offerCode)));
    $upgradeUrl = esc_url(site_url('/dashboard/upgrade'));

    $trialButtonHtml = '';
    if ($canStartTrial) {
        $trialButtonHtml = sprintf(
            '<button type="button" class="cnm-btn cnm-btn--secondary cnm-btn-trigger-trial" id="cnmBtnGateStartTrial">%s</button>',
            esc_html__('Start 7-Day Free Trial', 'cnm-dashboard')
        );
    }

    return sprintf(
        '<div class="cnm-pro-upgrade-card" id="cnmRhRestrictedCard" data-program="%s">'
        . '<div class="cnm-pro-upgrade-card__badge">%s PRO</div>'
        . '<h3 class="cnm-pro-upgrade-card__title">%s</h3>'
        . '<p class="cnm-pro-upgrade-card__message">%s</p>'
        . '<div class="cnm-pro-upgrade-card__actions">'
        . '%s'
        . '<a href="%s" class="cnm-btn cnm-btn--primary" id="cnmBtnGateUpgrade">%s</a>'
        . '<a href="%s" class="cnm-btn cnm-btn--ghost">%s</a>'
        . '</div>'
        . '</div>',
        esc_attr(strtolower($program)),
        esc_html($program),
        esc_html($title),
        esc_html($message),
        $trialButtonHtml,
        $checkoutUrl,
        esc_html__('Upgrade to Pro →', 'cnm-dashboard'),
        $upgradeUrl,
        esc_html__('Compare All Plans', 'cnm-dashboard')
    );
}
