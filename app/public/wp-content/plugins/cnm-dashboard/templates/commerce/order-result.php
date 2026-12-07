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
 * Supports Obsidian Dark + Daylight Light Mode + 100% Devanagari Hindi (`0` raw OS emojis).
 *
 * @var array|null $order Order record from wp_cnm_orders.
 */
if (!defined('ABSPATH')) {
    exit;
}

$cnmOrdUid = get_current_user_id();
$cnmOrdLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($cnmOrdUid) : 'en';
$cnmOrdHtmlAttrs = function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs($cnmOrdUid) : ('lang="' . esc_attr($cnmOrdLang) . '" data-cnm-lang="' . esc_attr($cnmOrdLang) . '"');
$cnmOrdPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmOrdDictVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$cnmOrdI18nVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';

$launchMap = [
    'reconnect' => ['url' => '/dashboard/courses', 'label' => 'Open RECONNECT Courses →'],
    'reinforce' => ['url' => '/dashboard/reinforce', 'label' => 'Open REINFORCE Workspace →'],
    'refocus'   => ['url' => '/dashboard/refocus', 'label' => 'Open REFOCUS Strategy Hub →'],
    'rewire'    => ['url' => '/dashboard/rewire', 'label' => 'Open REWIRE Studio →'],
    'rise'      => ['url' => '/dashboard/rise', 'label' => 'Open RISE Exam Cockpit →'],
    'full_cnm'  => ['url' => '/dashboard#today', 'label' => 'Launch All-5R Workspace →'],
];
?>
<!DOCTYPE html>
<html <?php echo $cnmOrdHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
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
            background: rgba(239, 68, 11, 0.15);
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
            gap: 12px;
            padding: 7px 0;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { color: var(--text-muted); }
        .detail-val { font-weight: 600; color: #fff; text-align: right; }
        .btn-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            background: var(--gold);
            color: #000;
            font-weight: 700;
            font-size: 14px;
            padding: 12px 24px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: opacity 0.15s;
        }
        .btn-action:hover { opacity: 0.9; }
        .btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            background: rgba(255,255,255,0.08);
            color: #fff;
            font-weight: 600;
            font-size: 13px;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            margin-left: 8px;
        }
        html[data-cnm-theme="light"] body { background: #F3F6FB !important; color: #0F172A !important; }
        html[data-cnm-theme="light"] .result-card { background: #FFFFFF !important; border-color: #D8E1EE !important; color: #0F172A !important; box-shadow: 0 10px 26px rgba(15,23,42,0.08) !important; }
        html[data-cnm-theme="light"] p.desc, html[data-cnm-theme="light"] .detail-label { color: #334155 !important; }
        html[data-cnm-theme="light"] .details-box { background: #F8FAFC !important; border-color: #E2E8F0 !important; }
        html[data-cnm-theme="light"] .detail-val { color: #0F172A !important; }
        html[data-cnm-theme="light"] .btn-secondary { background: #F1F5F9 !important; color: #0F172A !important; border: 1px solid #CBD5E1 !important; }
    </style>
</head>
<body>
    <div class="result-card">
        <?php if (!$order): ?>
            <div class="status-icon status-failed" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </div>
            <h1>Order Not Found</h1>
            <p class="desc">The specified order reference could not be located in our records.</p>
            <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="btn-action">Return to Plans</a>
        <?php else:
            $admissionStatus = (string) ($order['admission_status'] ?? '');
            $paymentStatus = (string) ($order['payment_status'] ?? '');
            $prodCode = strtolower((string) ($order['product_code'] ?? 'full_cnm'));
            $metadata = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
            $snapshot = $metadata['offer_snapshot'] ?? [];
            $dest = $launchMap[$prodCode] ?? $launchMap['full_cnm'];
        ?>
            <?php if ($admissionStatus === 'admitted'): ?>
                <div class="status-icon status-admitted" aria-hidden="true">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><polyline points="20 6 9 17 4 12"/></svg>
                </div>
                <h1 style="color: var(--success);">Admission Confirmed &amp; Verified</h1>
                <p class="desc">
                    Your payment has been cryptographically verified and your Pro access is active immediately. All your existing study progress has been preserved.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Enrolled Program</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html(strtoupper((string) $order['product_code'])); ?> (<?php echo esc_html((string) $order['offer_code']); ?>)</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Amount Paid</span>
                        <span class="detail-val" data-no-i18n="1">₹<?php echo esc_html(number_format(((int) $order['amount']) / 100, 2)); ?> <?php echo esc_html((string) $order['currency']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Access Period</span>
                        <span class="detail-val"><?php echo esc_html((string) ($snapshot['duration_days'] ?? 365)); ?> Days (Finite UTC Term)</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Status</span>
                        <span class="detail-val" style="color: var(--success);">Admitted &amp; Active</span>
                    </div>
                    <?php if (!empty($gstInvoice['invoice_number'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">GST Tax Invoice (SAC 999293)</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $gstInvoice['invoice_number']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px;">
                    <a href="<?php echo esc_url(site_url($dest['url'])); ?>" class="btn-action">
                        <?php echo esc_html($dest['label']); ?>
                    </a>
                    <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) $order['order_number']))); ?>" class="btn-secondary" style="margin-left: 0;" id="cnmBtnDownloadTaxInvoice">
                        Download Tax Invoice
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>" class="btn-secondary" style="margin-left: 0;">
                        View My Programs
                    </a>
                </div>

            <?php elseif ($admissionStatus === 'revoked'): ?>
                <div class="status-icon status-failed" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                </div>
                <h1 style="color: var(--danger);">Order Refunded / Access Revoked</h1>
                <p class="desc">
                    This order has been refunded or disputed and the associated program entitlement has been revoked. Your GST Tax Invoice and Credit Note remain accessible below.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Payment Status</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($paymentStatus)); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Reason</span>
                        <span class="detail-val"><?php echo esc_html((string) ($order['admission_error'] ?: 'Refunded / Revoked')); ?></span>
                    </div>
                </div>

                <div style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px;">
                    <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) $order['order_number']))); ?>" class="btn-action" id="cnmBtnDownloadTaxInvoice">
                        View GST Invoice &amp; Credit Note
                    </a>
                    <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" class="btn-secondary" style="margin-left: 0;">Refund Policy</a>
                </div>

            <?php elseif ($admissionStatus === 'failed'): ?>
                <div class="status-icon status-failed" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <h1 style="color: var(--danger);">Admission Processing Pending Review</h1>
                <p class="desc">
                    Your payment was received, and our team has been alerted to finalize your entitlement activation shortly.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Payment Status</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($paymentStatus)); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Notice</span>
                        <span class="detail-val" style="color: #ef4444;"><?php echo esc_html((string) ($order['admission_error'] ?: 'Automated sync pending admin retry')); ?></span>
                    </div>
                </div>

                <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="btn-action">Back to Workspace</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>" class="btn-secondary">Contact Support</a>

            <?php else: ?>
                <div class="status-icon status-pending" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <h1 style="color: var(--warning);">Payment Awaiting Confirmation</h1>
                <p class="desc">
                    We are waiting for payment gateway confirmation. If you have already completed the transaction, access will activate momentarily.
                </p>

                <div class="details-box">
                    <div class="detail-row">
                        <span class="detail-label">Order Reference</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $order['order_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Current Payment Status</span>
                        <span class="detail-val"><?php echo esc_html(strtoupper($paymentStatus)); ?></span>
                    </div>
                </div>

                <button type="button" onclick="window.location.reload();" class="btn-action">Refresh Status</button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n-dict.js', $cnmOrdPluginFile) . '?ver=' . rawurlencode($cnmOrdDictVer)); ?>" defer></script>
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n.js', $cnmOrdPluginFile) . '?ver=' . rawurlencode($cnmOrdI18nVer)); ?>" defer></script>
</body>
</html>
