<?php
/**
 * Shared Component: 9.9/10 Moment-of-Intent Pro Upgrade Gate Card & Soft-Lock Read-Only Banner
 *
 * Accepts `$opts` array:
 * - program: string ('reconnect'|'reinforce'|'refocus'|'rewire'|'rise')
 * - subtool_key: string (optional; auto-inferred from request URI when omitted)
 * - subtool_title / title: string
 * - message: string
 * - can_start_trial: bool
 * - offer_code: string
 * - legacy_error_message: string (preserved for existing HTTP 403 substring tests)
 * - card_id: string (preserved for existing DOM ID tests)
 * - is_readonly_banner: bool
 */
if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\Services\Commerce\StudentUpgradePersuasionService;

$opts = isset($opts) && is_array($opts) ? $opts : [];
$programCode = strtolower(trim((string) ($opts['program'] ?? '')));
$programUpper = strtoupper($programCode !== '' ? $programCode : 'PRO');
$offerMap = [
    'reconnect' => 'reconnect_full',
    'reinforce' => 'reinforce_full',
    'refocus'   => 'refocus_full',
    'rewire'    => 'rewire_full',
    'rise'      => 'rise_full',
];
$offerCode = (string) ($opts['offer_code'] ?? ($offerMap[$programCode] ?? 'full_cnm_pro'));
$trialStatus = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : [];
$canStartTrial = array_key_exists('can_start_trial', $opts)
    ? (bool) $opts['can_start_trial']
    : !empty($trialStatus['can_start_trial']);

$deepDiveSlug = in_array($programCode, ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'], true) ? $programCode : 'all-5r';
$deepDiveUrl  = site_url('/dashboard/upgrade/' . rawurlencode($deepDiveSlug));

if (!empty($opts['is_readonly_banner'])): ?>
    <div class="cnm-trial-ro-banner" id="cnmTrialExpiredReadonlyBanner" data-cnm-trial-readonly="1" role="status">
        <div class="cnm-trial-ro-banner-copy">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" aria-hidden="true" style="flex-shrink: 0;">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span>Your 7-day trial has ended — your saved progress below is safe in read-only view. Upgrade to Pro to continue editing.</span>
        </div>
        <div class="cnm-trial-ro-banner-actions">
            <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($offerCode))); ?>" class="cnm-upg-btn-primary">Upgrade to Pro &rarr;</a>
            <a href="<?php echo esc_url($deepDiveUrl); ?>" class="cnm-upg-btn-secondary">Compare Plans</a>
        </div>
    </div>
<?php
    return;
endif;

$subtoolKey = strtolower(trim((string) ($opts['subtool_key'] ?? '')));
if ($subtoolKey === '' && !empty($_SERVER['REQUEST_URI'])) {
    $reqPath = strtolower((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH));
    $uriKeyMap = [
        '/refocus/blueprint'         => 'blueprint',
        '/refocus/weekly-planner'    => 'weekly_planner',
        '/refocus/mock-autopsy'      => 'mock_autopsy',
        '/refocus/weekly-review'     => 'weekly_review',
        '/refocus/strategy-sessions' => 'strategy_sessions',
        '/reinforce/drills'          => 'reinforce_drills',
        '/reinforce/reassessments'   => 'reinforce_reassessments',
        '/reinforce/doubts'          => 'reinforce_doubts',
        '/reinforce/map'             => 'reinforce_map',
        '/courses/revisit'           => 'reconnect_revisit',
        '/courses/doubts'            => 'reconnect_doubts',
        '/courses/lesson/'           => 'reconnect_full_course',
        '/rewire/logs'               => 'rewire_logs',
        '/rewire/contracts'          => 'rewire_contracts',
        '/rise/analytics'            => 'rise_analytics',
        '/rise/autopsy'              => 'rise_autopsy',
        '/rise/rehearsal'            => 'rise_cockpit',
        '/live-sessions'             => 'live_sessions_join',
    ];
    foreach ($uriKeyMap as $needle => $mappedKey) {
        if (strpos($reqPath, $needle) !== false) {
            $subtoolKey = $mappedKey;
            break;
        }
    }
}

$persuasion = class_exists(StudentUpgradePersuasionService::class)
    ? StudentUpgradePersuasionService::getSubtoolGatePersuasion($programCode, $subtoolKey)
    : ['headline' => '', 'lead' => '', 'bullets' => [], 'deep_dive_url' => '/dashboard/upgrade'];

$cardId = trim((string) ($opts['card_id'] ?? 'cnmProUpgradeGateCard'));
$explicitTitle = trim((string) ($opts['subtool_title'] ?? ($opts['title'] ?? '')));
$subtoolTitle = $explicitTitle !== '' ? $explicitTitle : ((string) ($persuasion['headline'] ?: ($programUpper . ' Pro Workspace')));
$customLead = trim((string) ($opts['message'] ?? ''));
$leadCopy = $customLead !== '' ? $customLead : ((string) ($persuasion['lead'] ?: ('Unlock full access to ' . $programUpper . ' tools, saved study progress, and structured exam preparation.')));
$legacyMsg = trim((string) ($opts['legacy_error_message'] ?? ''));
$bullets = is_array($persuasion['bullets'] ?? null) ? $persuasion['bullets'] : [];
?>
<section class="cnm-pro-gate-card" id="<?php echo esc_attr($cardId); ?>" role="region" aria-label="<?php echo esc_attr($subtoolTitle); ?>">
    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
        <div class="cnm-upg-eyebrow" style="margin-bottom: 0;"><?php echo esc_html($programUpper); ?> &middot; PRO ACCESS</div>
        <span class="cnm-upg-daily-tag">~&#8377;14 / day &middot; 365 Days Access</span>
    </div>

    <h2 class="cnm-upg-title" style="font-size: 22px;"><?php echo esc_html($subtoolTitle); ?></h2>
    <p class="cnm-upg-sub" style="margin-bottom: 14px;"><?php echo esc_html($leadCopy); ?></p>

    <?php if (!empty($bullets)): ?>
        <ul class="cnm-upg-feat-list" style="margin-bottom: 16px;">
            <?php foreach ($bullets as $bItem): ?>
                <li>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true" style="margin-top: 2px; flex-shrink: 0;"><polyline points="20 6 9 17 4 12"/></svg>
                    <span><?php echo esc_html((string) $bItem); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($legacyMsg !== ''): ?>
        <p style="font-size: 12.5px; color: var(--cnm-refocus-text-subtle, #9FB0C7); margin: 0 0 18px;">
            <?php echo esc_html($legacyMsg); ?>
        </p>
    <?php endif; ?>

    <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
        <?php if ($canStartTrial): ?>
            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="tool_gate">
                Start 7-Day Free Trial
            </button>
        <?php endif; ?>
        <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($offerCode))); ?>" class="<?php echo $canStartTrial ? 'cnm-upg-btn-secondary' : 'cnm-upg-btn-primary'; ?>">
            Upgrade to <?php echo esc_html($programUpper); ?> Pro &mdash; &#8377;4,999/yr
        </a>
        <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-secondary">
            Unlock All 5 Programs &mdash; &#8377;14,999/yr
        </a>
        <a href="<?php echo esc_url($deepDiveUrl); ?>" class="cnm-upg-btn-secondary">
            Compare All Plans
        </a>
    </div>
</section>
