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
$cnmChkDictVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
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
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $cnmChkPluginFile) . '?ver=' . rawurlencode($cnmChkTokensVer)); ?>">
    <style>
        :root {
            --bg-main: #0b1120;
            --bg-card: #1e293b;
            --border-color: rgba(255, 255, 255, 0.1);
            --gold: #D6AF36;
            --gold-hover: #c49e2e;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-main);
            color: var(--text-main);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .cnm-checkout-container {
            max-width: 920px;
            width: 100%;
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 24px;
        }
        @media (max-width: 768px) {
            .cnm-checkout-container { grid-template-columns: 1fr; }
        }
        .cnm-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
        }
        .cnm-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 4px 10px;
            border-radius: 9999px;
            background: rgba(214, 175, 54, 0.15);
            color: var(--gold);
            border: 1px solid rgba(214, 175, 54, 0.3);
            margin-bottom: 12px;
        }
        h1 { font-size: 24px; font-weight: 800; color: #fff; margin-bottom: 8px; }
        p.subtitle { color: var(--text-muted); font-size: 14px; line-height: 1.5; margin-bottom: 20px; }
        .feature-list { list-style: none; margin: 20px 0; }
        .feature-list li {
            font-size: 13px;
            color: #cbd5e1;
            padding: 8px 0;
            border-bottom: 1px solid rgba(255,255,255,0.05);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .feature-list li span.check { color: var(--gold); font-weight: bold; }
        .price-box {
            background: rgba(0,0,0,0.25);
            border: 1px dashed rgba(214, 175, 54, 0.4);
            border-radius: 8px;
            padding: 16px;
            margin-top: 16px;
        }
        .price-label { font-size: 12px; color: var(--text-muted); text-transform: uppercase; }
        .price-value { font-size: 32px; font-weight: 800; color: var(--gold); margin: 4px 0; }
        .price-terms { font-size: 12px; color: #94a3b8; }
        
        .btn-checkout {
            width: 100%;
            background: var(--gold);
            color: #000;
            font-weight: 700;
            font-size: 15px;
            padding: 14px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.15s;
            margin-top: 10px;
            text-align: center;
            text-decoration: none;
            display: inline-block;
        }
        .btn-checkout:hover { background: var(--gold-hover); }
        .btn-checkout:disabled { opacity: 0.5; cursor: not-allowed; }
        .alert {
            padding: 12px 16px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 16px;
            display: none;
        }
        .alert-danger { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.3); color: #fca5a5; }
        .alert-warning { background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3); color: #fcd34d; }
        .alert-info { background: rgba(59, 130, 246, 0.15); border: 1px solid rgba(59, 130, 246, 0.3); color: #93c5fd; }
        .nav-back { display: inline-flex; align-items: center; min-height: 44px; color: var(--text-muted); text-decoration: none; font-size: 13px; font-weight: 600; margin-bottom: 16px; }
        .nav-back:hover { color: #fff; }
        .cnm-switch-plan-strip { max-width: 920px; width: 100%; display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .cnm-switch-pill { display: inline-flex; align-items: center; min-height: 44px; padding: 6px 12px; border-radius: 999px; border: 1px solid rgba(255,255,255,0.14); background: rgba(30,41,59,0.75); color: #cbd5e1; font-size: 12.5px; font-weight: 700; text-decoration: none; white-space: nowrap; }
        .cnm-switch-pill.is-active, .cnm-switch-pill:hover { border-color: var(--gold); color: var(--gold); background: rgba(214,175,54,0.14); }
        html[data-cnm-theme="light"] body { background: #F3F6FB !important; color: #0F172A !important; }
        html[data-cnm-theme="light"] .cnm-card { background: #FFFFFF !important; border-color: #D8E1EE !important; color: #0F172A !important; box-shadow: 0 8px 24px rgba(15,23,42,0.08) !important; }
        html[data-cnm-theme="light"] h1, html[data-cnm-theme="light"] h2 { color: #0F172A !important; }
        html[data-cnm-theme="light"] p.subtitle, html[data-cnm-theme="light"] .feature-list li, html[data-cnm-theme="light"] .price-terms, html[data-cnm-theme="light"] .price-label, html[data-cnm-theme="light"] .nav-back { color: #334155 !important; }
        html[data-cnm-theme="light"] .price-value { color: #92400E !important; }
        html[data-cnm-theme="light"] .price-box { background: #FFFBEB !important; border-color: #D97706 !important; }
        html[data-cnm-theme="light"] .alert-info { background: #EFF6FF !important; border-color: #93C5FD !important; color: #1E3A8A !important; }
        html[data-cnm-theme="light"] .alert-info .cnm-chk-subnote { color: #334155 !important; }
        html[data-cnm-theme="light"] .cnm-chk-assurance-box { background: #ECFDF5 !important; border-color: #6EE7B7 !important; color: #065F46 !important; }
        html[data-cnm-theme="light"] .cnm-chk-assurance-box .cnm-chk-subnote { color: #065F46 !important; }
        html[data-cnm-theme="light"] .alert-warning { background: #FFFBEB !important; border-color: #FCD34D !important; color: #92400E !important; }
        html[data-cnm-theme="light"] .alert-danger { background: #FEF2F2 !important; border-color: #FCA5A5 !important; color: #991B1B !important; }
        html[data-cnm-theme="light"] .cnm-switch-pill { background: #FFFFFF !important; border-color: #CBD5E1 !important; color: #334155 !important; }
        html[data-cnm-theme="light"] .cnm-switch-pill.is-active { background: #FFFBEB !important; border-color: #C88409 !important; color: #92400E !important; }
        .cnm-chk-field { margin-top: 12px; }
        .cnm-chk-field label { display: block; font-size: 12.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 5px; }
        .cnm-chk-field select, .cnm-chk-field input { width: 100%; min-height: 44px; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--border-color); background: rgba(15, 23, 42, 0.72); color: var(--text-main); font-size: 13.5px; }
        html[data-cnm-theme="light"] .cnm-chk-field select, html[data-cnm-theme="light"] .cnm-chk-field input { background: #F8FAFC !important; border-color: #CBD5E1 !important; color: #0F172A !important; }
        .cnm-gst-box { margin-top: 14px; padding: 12px 14px; border-radius: 8px; background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(255, 255, 255, 0.08); font-size: 12.5px; }
        .cnm-gst-row { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; color: #cbd5e1; }
        html[data-cnm-theme="light"] .cnm-gst-box { background: #F8FAFC !important; border-color: #E2E8F0 !important; }
        html[data-cnm-theme="light"] .cnm-gst-row { color: #334155 !important; }
    </style>
</head>
<body>
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div style="max-width: 920px; width: 100%; margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="nav-back" style="margin-bottom: 0;">&larr; Back to Plans &amp; Workspace</a>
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
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <div class="price-label">Program Fee</div>
                    <span class="cnm-badge" style="margin-bottom: 0;">
                        <?php echo ($offer['offer_code'] ?? '') === 'full_cnm_pro' ? '~₹41 / day · Save ₹9,996' : '~₹14 / day · 365 Days'; ?>
                    </span>
                </div>
                <div class="price-value">₹<?php echo esc_html(number_format($offer['amount'] / 100, 2)); ?> <span style="font-size: 14px; font-weight: normal; color: #94a3b8;"><?php echo esc_html($offer['currency']); ?></span></div>
                <div class="price-terms">
                    Term: <strong><?php echo esc_html($offer['access_terms']['duration_days'] ?? 365); ?> Days (1 Year)</strong> from activation. Single payment; finite UTC expiry.
                </div>
            </div>
        </div>

        <!-- Right: Identity & Checkout Trigger -->
        <div class="cnm-card" style="display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h2 style="font-size: 18px; margin-bottom: 16px;">Student Enrolment</h2>

                <div id="checkout-alert" class="alert alert-danger" role="alert" aria-live="assertive"></div>

                <?php if (!$isConfigured): ?>
                    <div class="alert alert-warning" style="display: block;">
                        <strong>Online Checkout Unavailable:</strong><br>
                        Payment gateway credentials are not configured on this server. Please contact an administrator.
                    </div>
                <?php endif; ?>

                <?php if ($isLoggedIn): ?>
                    <?php if ($isParent): ?>
                        <div class="alert alert-info" style="display: block;">
                            <strong>Parent-Pays Enrolment:</strong><br>
                            <span data-no-i18n="1">Payer: <?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)</span><br>
                            <span class="cnm-chk-subnote" style="font-size: 12px; color: #cbd5e1;">Entitlements will be activated directly on your selected linked student&rsquo;s account, with GST invoice issued to you.</span>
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
                            <div class="alert alert-warning" style="display: block;">
                                <strong>No Linked Student Found:</strong> Please link your student account from the Parent Portal before purchasing.
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="alert alert-info" style="display: block;">
                            <strong>Enrolling Active Student:</strong><br>
                            <span data-no-i18n="1"><?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)</span><br>
                            <span class="cnm-chk-subnote" style="font-size: 12px; color: #cbd5e1;">Your account identity and existing course history will be preserved.</span>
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
                        <label for="chk-buyer-gstin">Buyer GSTIN <span style="font-weight: 400;">(Optional — for business tax credit)</span></label>
                        <input type="text" id="chk-buyer-gstin" name="buyer_gstin" maxlength="15" placeholder="e.g. 27AABCU9603R1ZM" autocomplete="off" style="text-transform: uppercase;">
                    </div>

                    <div class="cnm-chk-assurance-box" style="padding: 12px 14px; border-radius: 8px; border: 1px solid rgba(16, 185, 129, 0.35); background: rgba(16, 185, 129, 0.08); font-size: 12.5px; line-height: 1.5; margin-top: 12px;">
                        <strong style="display: block; color: #10b981; margin-bottom: 3px;">100% Progress Continuity</strong>
                        <span class="cnm-chk-subnote">All saved Rank Snapshot ratings, Focus Block minutes, and study notes transfer automatically the second payment verifies.</span>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning" style="display: block;">
                        <strong>Authentication Required:</strong><br>
                        To ensure account ownership and protect student records, please sign in or create an account before enrolling.
                    </div>
                    <div style="display: flex; gap: 10px; margin-top: 14px;">
                        <a href="<?php echo esc_url($loginUrl); ?>" class="btn-checkout" style="background: rgba(255,255,255,0.1); color: #fff; margin-top: 0;">
                            Sign In
                        </a>
                        <a href="<?php echo esc_url($registerUrl); ?>" class="btn-checkout" style="background: var(--gold); color: #000; margin-top: 0;">
                            Create Account
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div style="border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px; margin-top: 16px;">
                    <div class="cnm-gst-box" id="cnmGstBreakdownBox" aria-live="polite">
                        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gold); margin-bottom: 6px;">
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
                        <div class="cnm-gst-row" id="gstIgstRow" style="display: none;">
                            <span>IGST (18%)</span>
                            <strong id="gstIgstVal">₹<?php echo esc_html(number_format(((int) $gstBreakdown['igst_paise']) / 100, 2)); ?></strong>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; font-size: 14px; margin: 12px 0 8px;">
                        <span style="color: var(--text-muted);">Total Payable (Incl. 18% GST):</span>
                        <strong style="color: var(--gold); font-size: 17px;">₹<?php echo esc_html(number_format($offer['amount'] / 100, 2)); ?></strong>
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

                    <p style="text-align: center; font-size: 11.5px; color: var(--text-muted); margin-top: 10px; line-height: 1.5;">
                        By proceeding, you agree to our
                        <a href="<?php echo esc_url(home_url('/terms')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--gold);">Terms of Service</a>,
                        <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--gold);">Privacy Policy</a>, and
                        <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--gold);">Refund Policy</a>.
                    </p>

                    <p style="display: flex; align-items: center; justify-content: center; gap: 6px; text-align: center; font-size: 11px; color: #64748b; margin-top: 8px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>256-bit Encrypted &bull; Server-Verified &bull; Instant GST Tax Invoice</span>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Razorpay Checkout & CNMUI Integration -->
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-ui-primitives.js', $cnmChkPluginFile) . '?ver=' . rawurlencode($cnmChkUiVer)); ?>"></script>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        const offerCode = <?php echo wp_json_encode($offer['offer_code'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const offerAmountPaise = <?php echo (int) $offer['amount']; ?>;
        const supplierState = <?php echo wp_json_encode($supplierState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const gatewayKey = <?php echo wp_json_encode($gatewayKeyId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const ordersRestUrl = <?php echo wp_json_encode($ordersRestUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const restNonce = <?php echo wp_json_encode($restNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const isLoggedIn = <?php echo wp_json_encode($isLoggedIn, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const studentScope = <?php echo wp_json_encode(get_current_user_id() ?: 'guest', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        function fmtInr(paise) {
            return '₹' + (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function updateLiveGstBreakdown() {
            const stateEl = document.getElementById('chk-buyer-state');
            const selectedState = stateEl ? stateEl.value : supplierState;
            const isIntra = selectedState.toLowerCase().trim() === supplierState.toLowerCase().trim();
            const taxable = Math.round((offerAmountPaise * 10000) / 11800);
            const gstTotal = offerAmountPaise - taxable;
            const cgst = Math.floor(gstTotal / 2);
            const sgst = gstTotal - cgst;

            const elTax = document.getElementById('gstTaxableVal');
            const elCgst = document.getElementById('gstCgstVal');
            const elSgst = document.getElementById('gstSgstVal');
            const elIgst = document.getElementById('gstIgstVal');
            const rowCgst = document.getElementById('gstCgstRow');
            const rowSgst = document.getElementById('gstSgstRow');
            const rowIgst = document.getElementById('gstIgstRow');

            if (elTax) elTax.textContent = fmtInr(taxable);
            if (isIntra) {
                if (rowCgst) rowCgst.style.display = 'flex';
                if (rowSgst) rowSgst.style.display = 'flex';
                if (rowIgst) rowIgst.style.display = 'none';
                if (elCgst) elCgst.textContent = fmtInr(cgst);
                if (elSgst) elSgst.textContent = fmtInr(sgst);
            } else {
                if (rowCgst) rowCgst.style.display = 'none';
                if (rowSgst) rowSgst.style.display = 'none';
                if (rowIgst) rowIgst.style.display = 'flex';
                if (elIgst) elIgst.textContent = fmtInr(gstTotal);
            }
        }

        const buyerStateSel = document.getElementById('chk-buyer-state');
        if (buyerStateSel) {
            buyerStateSel.addEventListener('change', updateLiveGstBreakdown);
            updateLiveGstBreakdown();
        }

        // Stable checkout action ID scoped to student and offer
        const actionStorageKey = 'cnm_chk_' + studentScope + '_' + offerCode;
        let checkoutActionId = sessionStorage.getItem(actionStorageKey);
        if (!checkoutActionId) {
            checkoutActionId = 'chk_' + studentScope + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            sessionStorage.setItem(actionStorageKey, checkoutActionId);
        }

        const btnPay = document.getElementById('btn-pay');
        const alertBox = document.getElementById('checkout-alert');

        function showAlert(msg) {
            alertBox.textContent = msg;
            alertBox.style.display = 'block';
        }

        function hideAlert() {
            alertBox.style.display = 'none';
        }

        if (btnPay) {
            btnPay.addEventListener('click', async function() {
                hideAlert();
                btnPay.disabled = true;
                btnPay.textContent = 'Initiating Secure Order...';

                try {
                    const beneficiaryEl = document.getElementById('chk-beneficiary-student');
                    const stateEl = document.getElementById('chk-buyer-state');
                    const gstinEl = document.getElementById('chk-buyer-gstin');
                    const reqPayload = {
                        offer_code: offerCode,
                        action_id: checkoutActionId,
                        buyer_state: stateEl ? stateEl.value : supplierState,
                        buyer_gstin: gstinEl ? gstinEl.value.trim().toUpperCase() : ''
                    };
                    if (beneficiaryEl && beneficiaryEl.value) {
                        reqPayload.beneficiary_student_id = parseInt(beneficiaryEl.value, 10);
                    }

                    // 1. Initiate or resume server-authoritative order using stable action ID
                    const res = await fetch(ordersRestUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce
                        },
                        body: JSON.stringify(reqPayload)
                    });

                    const order = await res.json();

                    if (!res.ok) {
                        showAlert(order.error || 'Failed to initiate order. Please try again.');
                        btnPay.disabled = false;
                        btnPay.textContent = 'Proceed to Secure Payment →';
                        return;
                    }

                    // If order was already admitted previously, redirect immediately
                    if (order.already_admitted && order.redirect_url) {
                        sessionStorage.removeItem(actionStorageKey);
                        window.location.href = order.redirect_url;
                        return;
                    }

                    // 2. Trigger Razorpay Checkout
                    if (typeof Razorpay !== 'undefined' && gatewayKey) {
                        const options = {
                            key: gatewayKey,
                            amount: order.amount,
                            currency: order.currency,
                            name: "CNM Academic Portal",
                            description: "Enrolment — " + offerCode,
                            order_id: order.gateway_order_id,
                            modal: {
                                ondismiss: function () {
                                    btnPay.disabled = false;
                                    btnPay.textContent = 'Proceed to Secure Payment →';
                                    showAlert('Payment checkout was dismissed. You can retry whenever ready.');
                                }
                            },
                            handler: async function (response) {
                                btnPay.textContent = 'Verifying Payment...';
                                await verifyCallback(order.order_id, {
                                    gateway_payment_id: response.razorpay_payment_id,
                                    gateway_order_id: response.razorpay_order_id,
                                    gateway_signature: response.razorpay_signature
                                });
                            },
                            theme: { color: "#D6AF36" }
                        };
                        const rzp = new Razorpay(options);
                        rzp.on('payment.failed', function (response) {
                            showAlert('Payment failed: ' + (response.error.description || 'Transaction declined.'));
                            btnPay.disabled = false;
                            btnPay.textContent = 'Proceed to Secure Payment →';
                        });
                        rzp.open();
                    } else {
                        showAlert('Razorpay checkout library could not be loaded. Please refresh or contact support.');
                        btnPay.disabled = false;
                        btnPay.textContent = 'Proceed to Secure Payment →';
                    }
                } catch (err) {
                    showAlert('Network error: ' + err.message);
                    btnPay.disabled = false;
                    btnPay.textContent = 'Proceed to Secure Payment →';
                }
            });
        }

        async function verifyCallback(orderId, payload) {
            try {
                const res = await fetch(`${ordersRestUrl}/${orderId}/verify-browser-callback`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify(payload)
                });
                const result = await res.json();
                if (res.ok && result.success) {
                    sessionStorage.removeItem(actionStorageKey);
                    window.location.href = result.redirect_url || `/checkout/result/${result.order_number}`;
                } else {
                    showAlert(result.error || 'Payment verification failed.');
                    if (btnPay) {
                        btnPay.disabled = false;
                        btnPay.textContent = 'Proceed to Secure Payment →';
                    }
                }
            } catch (e) {
                showAlert('Error verifying payment: ' + e.message);
                if (btnPay) {
                    btnPay.disabled = false;
                    btnPay.textContent = 'Proceed to Secure Payment →';
                }
            }
        }
    </script>
<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n-dict.js', $cnmChkPluginFile) . '?ver=' . rawurlencode($cnmChkDictVer)); ?>" defer></script>
<script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n.js', $cnmChkPluginFile) . '?ver=' . rawurlencode($cnmChkI18nVer)); ?>" defer></script>
</body>
</html>
