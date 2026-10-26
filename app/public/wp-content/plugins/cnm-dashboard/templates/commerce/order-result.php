<?php
/**
 * Commercial Order & Admission Result Screen
 *
 * Route: /checkout/result/{order_number}
 * Renders distinct visual outcomes for:
 * 1. Verified Admission (admitted)
 * 2. Pending Admission (pending / processing)
 * 3. Failed Admission (failed)
 *
 * @var array|null $order Order record from wp_cnm_orders.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM LMS — Enrolment Status</title>
    <style>
        :root {
            --bg-main: #0b1120;
            --bg-card: #1e293b;
            --border-color: rgba(255, 255, 255, 0.1);
            --gold: #D6AF36;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-main);
            color: var(--text-main);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .result-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            max-width: 600px;
            width: 100%;
            padding: 36px 32px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.4);
            text-align: center;
        }
        .status-icon {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin: 0 auto 20px;
        }
        .status-admitted {
            background: rgba(16, 185, 129, 0.15);
            border: 2px solid var(--success);
            color: var(--success);
        }
        .status-pending {
            background: rgba(245, 158, 11, 0.15);
            border: 2px solid var(--warning);
            color: var(--warning);
        }
        .status-failed {
            background: rgba(239, 68, 68, 0.15);
            border: 2px solid var(--danger);
            color: var(--danger);
        }
        h1 { font-size: 22px; font-weight: 800; margin-bottom: 8px; }
        p.desc { font-size: 14px; color: var(--text-muted); line-height: 1.5; margin-bottom: 24px; }
        .details-box {
            background: rgba(0,0,0,0.25);
            border: 1px solid rgba(255,255,255,0.06);
            border-radius: 8px;
            padding: 18px;
            text-align: left;
            margin-bottom: 24px;
            font-size: 13px;
        }
        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 7px 0;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { color: var(--text-muted); }
        .detail-val { font-weight: 600; color: #fff; }
        .btn-action {
            display: inline-block;
            background: var(--gold);
            color: #000;
            font-weight: 700;
            font-size: 14px;
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            transition: opacity 0.15s;
        }
        .btn-action:hover { opacity: 0.9; }
        .btn-secondary {
            display: inline-block;
            background: rgba(255,255,255,0.08);
            color: #fff;
            font-weight: 600;
            font-size: 13px;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            margin-left: 8px;
        }
    </style>
</head>
<body>
    <div class="result-card">
        <?php if (!$order): ?>
            <div class="status-icon status-failed">✕</div>
            <h1>Order Not Found</h1>
            <p class="desc">The specified order reference could not be located in our records.</p>
            <a href="<?php echo esc_url(site_url('/checkout')); ?>" class="btn-action">Return to Offers</a>
        <?php else: 
            $admissionStatus = $order['admission_status'];
            $paymentStatus = $order['payment_status'];
            $metadata = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
            $snapshot = $metadata['offer_snapshot'] ?? [];
        ?>
            <?php if ($admissionStatus === 'admitted'): ?>
                <div class="status-icon status-admitted">✓</div>
                <h1 style="color: var(--success);">Admission Confirmed & Verified</h1>
                <p class="desc">
                    Your payment has been cryptographically verified and your product entitlement is now active.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val"><?php echo esc_html($order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Enrolled Program</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($order['product_code'])); ?> (<?php echo esc_html($order['offer_code']); ?>)</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Amount Paid</span>
                        <span class="detail-val">₹<?php echo esc_html(number_format($order['amount'] / 100, 2)); ?> <?php echo esc_html($order['currency']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Access Period</span>
                        <span class="detail-val"><?php echo esc_html($snapshot['duration_days'] ?? 365); ?> Days (Finite UTC Term)</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Status</span>
                        <span class="detail-val" style="color: var(--success);">Admitted & Active</span>
                    </div>
                </div>

                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn-action">
                    Open Course Catalogue &rarr;
                </a>

            <?php elseif ($admissionStatus === 'failed'): ?>
                <div class="status-icon status-failed">✕</div>
                <h1 style="color: var(--danger);">Admission Processing Pending Review</h1>
                <p class="desc">
                    Your payment was received, but automatic entitlement provisioning encountered a temporary error.
                    Our administrative team has been alerted and access will be provisioned shortly.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val"><?php echo esc_html($order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Payment Status</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($paymentStatus)); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Notice</span>
                        <span class="detail-val" style="color: #fca5a5;"><?php echo esc_html($order['admission_error'] ?: 'Automated sync pending admin retry'); ?></span>
                    </div>
                </div>

                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn-action">Check Catalogue</a>
                <a href="mailto:support@cnm.ac" class="btn-secondary">Contact Support</a>

            <?php else: ?>
                <!-- Pending State -->
                <div class="status-icon status-pending">⏳</div>
                <h1 style="color: var(--warning);">Payment Awaiting Confirmation</h1>
                <p class="desc">
                    We are waiting for payment gateway confirmation. If you have already completed the transaction, access will activate momentarily.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val"><?php echo esc_html($order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Current Payment Status</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($paymentStatus)); ?></span>
                    </div>
                </div>

                <button onclick="window.location.reload();" class="btn-action">Refresh Status ↻</button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
