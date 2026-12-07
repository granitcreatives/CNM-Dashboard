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
?>
<html <?php echo $cnmChkHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM LMS — Enrolment & Checkout</title>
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
    </style>
</head>
<body>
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

    <div class="cnm-checkout-container">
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

                <div id="checkout-alert" class="alert alert-danger"></div>

                <?php if (!$isConfigured): ?>
                    <div class="alert alert-warning" style="display: block;">
                        <strong>Online Checkout Unavailable:</strong><br>
                        Payment gateway credentials are not configured on this server. Please contact an administrator.
                    </div>
                <?php endif; ?>

                <?php if ($isLoggedIn): ?>
                    <div class="alert alert-info" style="display: block;">
                        <strong>Enrolling Active Student:</strong><br>
                        <span data-no-i18n="1"><?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)</span><br>
                        <span class="cnm-chk-subnote" style="font-size: 12px; color: #cbd5e1;">Your account identity and existing course history will be preserved.</span>
                    </div>
                    <div class="cnm-chk-assurance-box" style="padding: 12px 14px; border-radius: 8px; border: 1px solid rgba(16, 185, 129, 0.35); background: rgba(16, 185, 129, 0.08); font-size: 12.5px; line-height: 1.5; margin-top: 10px;">
                        <strong style="display: block; color: #10b981; margin-bottom: 3px;">100% Progress Continuity</strong>
                        <span class="cnm-chk-subnote">All your saved Rank Snapshot ratings, Focus Block minutes, and study notes transfer automatically the second payment verifies.</span>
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
                <div style="border-top: 1px solid rgba(255,255,255,0.08); padding-top: 16px; margin-top: 16px;">
                    <div style="display: flex; justify-content: space-between; font-size: 14px; margin-bottom: 6px;">
                        <span style="color: var(--text-muted);">Total Payable:</span>
                        <strong style="color: var(--gold); font-size: 16px;">₹<?php echo esc_html(number_format($offer['amount'] / 100, 2)); ?></strong>
                    </div>

                    <?php if ($isLoggedIn && $isConfigured): ?>
                        <button type="button" id="btn-pay" class="btn-checkout">
                            Proceed to Secure Payment &rarr;
                        </button>
                    <?php elseif (!$isLoggedIn): ?>
                        <a href="<?php echo esc_url($loginUrl); ?>" class="btn-checkout">
                            Sign In to Complete Purchase &rarr;
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn-checkout" disabled>
                            Checkout Disabled (No Gateway)
                        </button>
                    <?php endif; ?>

                    <p style="display: flex; align-items: center; justify-content: center; gap: 6px; text-align: center; font-size: 11px; color: #64748b; margin-top: 10px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>256-bit Encrypted &bull; Server-Verified &bull; Immediate Activation</span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Razorpay Checkout Integration -->
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        const offerCode = <?php echo json_encode($offer['offer_code']); ?>;
        const gatewayKey = <?php echo json_encode($gatewayKeyId); ?>;
        const ordersRestUrl = <?php echo json_encode($ordersRestUrl); ?>;
        const restNonce = <?php echo json_encode($restNonce); ?>;
        const isLoggedIn = <?php echo json_encode($isLoggedIn); ?>;
        const studentScope = <?php echo json_encode(get_current_user_id() ?: 'guest'); ?>;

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
                    // 1. Initiate or resume server-authoritative order using stable action ID
                    const res = await fetch(ordersRestUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce
                        },
                        body: JSON.stringify({ offer_code: offerCode, action_id: checkoutActionId })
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
