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
<html lang="en">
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
        .nav-back { display: inline-block; color: var(--text-muted); text-decoration: none; font-size: 13px; margin-bottom: 16px; }
        .nav-back:hover { color: #fff; }
    </style>
</head>
<body>
    <div style="max-width: 920px; width: 100%; margin-bottom: 12px;">
        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="nav-back">&larr; Back to Catalogue</a>
    </div>

    <div class="cnm-checkout-container">
        <!-- Left: Offer Showcase -->
        <div class="cnm-card">
            <span class="cnm-badge"><?php echo esc_html(strtoupper($offer['product_code'])); ?> ENROLMENT</span>
            <h1><?php echo esc_html($offer['title']); ?></h1>
            <p class="subtitle"><?php echo esc_html($offer['description']); ?></p>

            <ul class="feature-list">
                <li><span class="check">✓</span> <span>Conceptual video lectures & authoritative lecture notes</span></li>
                <li><span class="check">✓</span> <span>Protected download & in-browser viewing of topic PDF resources</span></li>
                <li><span class="check">✓</span> <span>Topic-linked multiple choice checkpoint evaluations</span></li>
                <li><span class="check">✓</span> <span>Concept &harr; Practice cross-program curriculum navigation</span></li>
                <li><span class="check">✓</span> <span>Unified Student & Parent learning progress tracking</span></li>
            </ul>

            <div class="price-box">
                <div class="price-label">Server-Authoritative Provisional Price</div>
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
                        <?php echo esc_html($currentUser->display_name); ?> (<?php echo esc_html($currentUser->user_email); ?>)<br>
                        <span style="font-size: 12px; color: #cbd5e1;">Your account identity and existing course history will be preserved.</span>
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

                    <p style="text-align: center; font-size: 11px; color: #64748b; margin-top: 10px;">
                        🔒 256-bit Encrypted &bull; Server-Verified &bull; Immediate Activation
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
</body>
</html>
