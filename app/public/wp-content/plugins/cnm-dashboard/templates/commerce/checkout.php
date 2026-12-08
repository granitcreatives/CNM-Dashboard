<?php
/**
 * Student Offer & Checkout Template
 *
 * Route: /checkout
 * Displays server-authoritative offer terms, pricing, guest identity safeguards,
 * and gateway checkout trigger.
 *
 * @var array   $offer         Authoritative offer configuration.
 * @var WP_User $currentUser   Current WordPress user object.
 * @var bool    $isLoggedIn    Whether user is authenticated.
 * @var bool    $isConfigured  Whether gateway credentials are configured.
 * @var string  $gatewayKeyId  Public gateway key ID.
 * @var string  $ordersRestUrl Generated REST API URL for orders.
 * @var string  $restNonce     WordPress REST API nonce.
 * @var string  $loginUrl      URL to log in before purchasing.
 * @var string  $registerUrl   URL to register before purchasing.
 */
?>
<!DOCTYPE html>
<?php
$cnmChkUid = !empty($currentUser->ID) ? (int) $currentUser->ID : 0;
$cnmChkLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($cnmChkUid) : 'en';
$cnmChkHtmlAttrs = function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs($cnmChkUid) : ('lang="' . esc_attr($cnmChkLang) . '" data-cnm-lang="' . esc_attr($cnmChkLang) . '"');
$cnmChkPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmChkI18nVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$cnmChkTokensVer = is_file(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') : '1.0.0';
$cnmChkUiVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') : '1.0.0';
$isParent = !empty($isParent);
$linkedStudents = is_array($linkedStudents ?? null) ? $linkedStudents : [];
$selectedStudentId = (int) ($selectedStudentId ?? 0);
$supplierState = (string) ($supplierState ?? \CNM\Dashboard\Commerce\GstInvoiceService::getSupplierState());
$indianStates = is_array($indianStates ?? null) ? $indianStates : array_keys(\CNM\Dashboard\Commerce\GstInvoiceService::INDIAN_STATES);
$gstBreakdown = is_array($gstBreakdown ?? null) ? $gstBreakdown : \CNM\Dashboard\Commerce\GstInvoiceService::calculateGstBreakdown((int) ($offer['amount'] ?? 0), $supplierState, true);
?>
<html <?php echo $cnmChkHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM LMS — Enrolment & Checkout</title>
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
    <?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<script type="application/json" id="cnmLangConfigJson"><?php echo wp_json_encode(function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($cnmChkUid) : ['lang' => $cnmChkLang], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, false); ?>
</head>
<body class="cnm-checkout-page">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-max-w-xl cnm-u-w-full cnm-u-mb-3 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap">
        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="nav-back cnm-u-mb-0">&larr; Back to Plans &amp; Workspace</a>
        <?php if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmChkLang, 'checkout'); } ?>
    </div>
    <?php
    $curOfferCode = (string) ($offer['offer_code'] ?? '');
    $switchPlans = [
        'full_cnm_pro'   => 'All-5R Pro Pass ₹14,999',
        'reconnect_full' => 'RECONNECT ₹4,999',
        'reinforce_full' => 'REINFORCE ₹4,999',
        'refocus_full'   => 'REFOCUS ₹4,999',
        'rewire_full'    => 'REWIRE ₹4,999',
        'rise_full'      => 'RISE ₹4,999',
    ];
    ?>
    <nav class="cnm-switch-plan-strip" aria-label="Switch Plan">
        <?php foreach ($switchPlans as $spCode => $spLabel): ?>
            <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($spCode))); ?>" class="cnm-switch-pill<?php echo $curOfferCode === $spCode ? ' is-active' : ''; ?>"><?php echo esc_html($spLabel); ?></a>
        <?php endforeach; ?>
    </nav>

    <main id="main-content" class="cnm-checkout-container" tabindex="-1">
        <!-- Left: Offer Showcase -->
        <div class="cnm-card">
            <span class="cnm-badge"><?php echo esc_html(strtoupper($offer['product_code'])); ?> ENROLMENT</span>
            <h1><?php echo esc_html($offer['title']); ?></h1>
            <p class="subtitle"><?php echo esc_html($offer['description']); ?></p>

            <?php
            $offerFeatures = !empty($offer['features']) && is_array($offer['features']) ? $offer['features'] : [
                'Conceptual video lectures & structured lecture notes',
                'Topic PDF resources & chapter cheat sheets',
                'Topic-linked multiple choice checkpoint practice',
                'Concept & Practice cross-program curriculum navigation',
                'Unified Student & Parent learning progress tracking',
            ];
            ?>
            <ul class="feature-list">
                <?php foreach ($offerFeatures as $feat): ?>
                    <li><span class="check">✓</span> <span><?php echo esc_html((string) $feat); ?></span></li>
                <?php endforeach; ?>
            </ul>

            <div class="price-box">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-u-flex-wrap">
                    <div class="price-label">Program Fee</div>
                    <span class="cnm-badge cnm-u-mb-0">
                        <?php echo ($offer['offer_code'] ?? '') === 'full_cnm_pro' ? '~₹41 / day · Save ₹9,996' : '~₹14 / day · 365 Days'; ?>
                    </span>
                </div>
                <div class="price-value">₹<?php echo esc_html(number_format($offer['amount'] / 100, 2)); ?> <span class="cnm-fs-base cnm-fw-normal cnm-u-color-muted"><?php echo esc_html($offer['currency']); ?></span></div>
                <div class="price-terms">
                    Term: <strong><?php echo esc_html($offer['access_terms']['duration_days'] ?? 365); ?> Days (1 Year)</strong> from activation. Single payment; finite UTC expiry.
                </div>
            </div>
        </div>

        <!-- Right: Identity & Checkout Trigger -->
        <div class="cnm-card cnm-u-flex cnm-u-flex-col cnm-u-justify-between">
            <div>
                <h2 class="cnm-fs-xl cnm-u-mb-4">Student Enrolment</h2>

                <div id="checkout-alert" class="alert alert-danger" role="alert" aria-live="assertive"></div>

                <?php if (!$isConfigured): ?>
                    <div class="alert alert-warning cnm-u-block">
                        <strong>Online Checkout Unavailable:</strong><br>
                        Payment gateway credentials are not configured on this server. Please contact an administrator.
                    </div>
                <?php endif; ?>

                <?php if ($isLoggedIn): ?>
                    <?php if ($isParent): ?>
                        <div class="alert alert-info cnm-u-block">
                            <strong>Parent-Pays Enrolment:</strong><br>
                            <span data-no-i18n="1">Payer: <?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)</span><br>
                            <span class="cnm-chk-subnote cnm-fs-sm cnm-u-color-secondary">Entitlements will be activated directly on your selected linked student&rsquo;s account, with GST invoice issued to you.</span>
                        </div>
                        <?php if (!empty($linkedStudents)): ?>
                            <div class="cnm-chk-field">
                                <label for="chk-beneficiary-student">Enroll Linked Student</label>
                                <select id="chk-beneficiary-student" name="beneficiary_student_id">
                                    <?php foreach ($linkedStudents as $ls): ?>
                                        <option value="<?php echo (int) $ls['id']; ?>" <?php echo ((int) $ls['id'] === $selectedStudentId) ? 'selected' : ''; ?>>
                                            <?php echo esc_html($ls['display_name'] . ' (#' . $ls['id'] . ($ls['target_exam'] ? ' · ' . $ls['target_exam'] : '') . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning cnm-u-block">
                                <strong>No Linked Student Found:</strong> Please link your student account from the Parent Portal before purchasing.
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="alert alert-info cnm-u-block">
                            <strong>Enrolling Active Student:</strong><br>
                            <span data-no-i18n="1"><?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)</span><br>
                            <span class="cnm-chk-subnote cnm-fs-sm cnm-u-color-secondary">Your account identity and existing course history will be preserved.</span>
                        </div>
                    <?php endif; ?>

                    <div class="cnm-chk-field">
                        <label for="chk-buyer-state">Billing State / Place of Supply (India GST)</label>
                        <select id="chk-buyer-state" name="buyer_state">
                            <?php foreach ($indianStates as $stName): ?>
                                <option value="<?php echo esc_attr($stName); ?>" <?php echo strcasecmp($stName, $supplierState) === 0 ? 'selected' : ''; ?>>
                                    <?php echo esc_html($stName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cnm-chk-field">
                        <label for="chk-buyer-gstin">Buyer GSTIN <span class="cnm-fw-normal">(Optional — for business tax credit)</span></label>
                        <input type="text" id="chk-buyer-gstin" name="buyer_gstin" maxlength="15" placeholder="e.g. 27AABCU9603R1ZM" autocomplete="off" class="cnm-uppercase">
                    </div>

                    <div class="cnm-chk-assurance-box cnm-pad-card-sm cnm-radius-ctrl cnm-border-success cnm-bg-success-soft cnm-fs-sm cnm-leading-normal cnm-u-mt-3">
                        <strong class="cnm-u-block cnm-u-color-emerald cnm-mb-1">100% Progress Continuity</strong>
                        <span class="cnm-chk-subnote">All saved Rank Snapshot ratings, Focus Block minutes, and study notes transfer automatically the second payment verifies.</span>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning cnm-u-block">
                        <strong>Authentication Required:</strong><br>
                        To ensure account ownership and protect student records, please sign in or create an account before enrolling.
                    </div>
                    <div class="cnm-u-flex cnm-gap-2 cnm-mt-3">
                        <a href="<?php echo esc_url($loginUrl); ?>" class="btn-checkout cnm-bg-subtle cnm-text-white cnm-mt-0">
                            Sign In
                        </a>
                        <a href="<?php echo esc_url($registerUrl); ?>" class="btn-checkout cnm-bg-gold cnm-text-gold-ink cnm-mt-0">
                            Create Account
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="cnm-border-t cnm-pt-3 cnm-u-mt-4">
                    <div class="cnm-gst-box" id="cnmGstBreakdownBox" aria-live="polite">
                        <div class="cnm-fs-xs cnm-u-font-bold cnm-uppercase cnm-tracking-wider cnm-text-gold cnm-mb-2">
                            Indian GST Breakdown (18% Inclusive &middot; SAC 999293)
                        </div>
                        <div class="cnm-gst-row">
                            <span>Base Taxable Value</span>
                            <strong id="gstTaxableVal">₹<?php echo esc_html(number_format(((int) $gstBreakdown['taxable_paise']) / 100, 2)); ?></strong>
                        </div>
                        <div class="cnm-gst-row" id="gstCgstRow">
                            <span>CGST (9%)</span>
                            <strong id="gstCgstVal">₹<?php echo esc_html(number_format(((int) $gstBreakdown['cgst_paise']) / 100, 2)); ?></strong>
                        </div>
                        <div class="cnm-gst-row" id="gstSgstRow">
                            <span>SGST (9%)</span>
                            <strong id="gstSgstVal">₹<?php echo esc_html(number_format(((int) $gstBreakdown['sgst_paise']) / 100, 2)); ?></strong>
                        </div>
                        <div class="cnm-gst-row cnm-u-hidden" id="gstIgstRow">
                            <span>IGST (18%)</span>
                            <strong id="gstIgstVal">₹<?php echo esc_html(number_format(((int) $gstBreakdown['igst_paise']) / 100, 2)); ?></strong>
                        </div>
                    </div>

                    <div class="cnm-u-flex cnm-u-justify-between cnm-fs-base cnm-mt-3 cnm-mb-2">
                        <span class="cnm-text-muted">Total Payable (Incl. 18% GST):</span>
                        <strong class="cnm-text-gold cnm-fs-lg">₹<?php echo esc_html(number_format($offer['amount'] / 100, 2)); ?></strong>
                    </div>

                    <?php if ($isLoggedIn && $isConfigured && (!$isParent || !empty($linkedStudents))): ?>
                        <button type="button" id="btn-pay" class="btn-checkout">
                            Proceed to Secure Payment &rarr;
                        </button>
                    <?php elseif (!$isLoggedIn): ?>
                        <a href="<?php echo esc_url($loginUrl); ?>" class="btn-checkout">
                            Sign In to Complete Purchase &rarr;
                        </a>
                    <?php elseif ($isParent && empty($linkedStudents)): ?>
                        <a href="<?php echo esc_url(home_url('/parent')); ?>" class="btn-checkout">
                            Link Student in Parent Portal &rarr;
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn-checkout" disabled>
                            Checkout Disabled (No Gateway)
                        </button>
                    <?php endif; ?>

                    <p class="cnm-u-text-center cnm-fs-xs cnm-text-muted cnm-mt-2 cnm-leading-normal">
                        By proceeding, you agree to our
                        <a href="<?php echo esc_url(home_url('/terms')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold">Terms of Service</a>,
                        <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold">Privacy Policy</a>, and
                        <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" target="_blank" rel="noopener noreferrer" class="cnm-text-gold">Refund Policy</a>.
                    </p>

                    <p class="cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-gap-2 cnm-u-text-center cnm-fs-xs cnm-u-color-muted cnm-u-mt-2">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>256-bit Encrypted &bull; Server-Verified &bull; Instant GST Tax Invoice</span>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Razorpay Checkout & CNMUI Integration -->
    <?php
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
    cnm_enqueue_print_script('https://checkout.razorpay.com/v1/checkout.js', 'razorpay-checkout', [], false, false);
    ?>
    <script type="application/json" id="cnmCheckoutCfgJson"><?php echo wp_json_encode([
        'offerCode'        => (string) ($offer['offer_code'] ?? ''),
        'offerAmountPaise' => (int) ($offer['amount'] ?? 0),
        'supplierState'    => (string) $supplierState,
        'gatewayKey'       => (string) $gatewayKeyId,
        'ordersRestUrl'    => (string) $ordersRestUrl,
        'restNonce'        => (string) $restNonce,
        'isLoggedIn'       => (bool) $isLoggedIn,
        'studentScope'     => get_current_user_id() ?: 'guest',
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
<?php cnm_enqueue_print_script('js/cnm-i18n.js', 'cnm-i18n', [], true); ?>
</body>
</html>
