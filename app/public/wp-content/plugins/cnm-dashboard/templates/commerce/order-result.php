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
<?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
<?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<script type="application/json" id="cnmLangConfigJson"><?php echo wp_json_encode(function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($cnmOrdUid) : ['lang' => $cnmOrdLang], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, false); ?>
</head>
<body class="cnm-order-result-page">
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
                <h1 class="cnm-text-success">Admission Confirmed &amp; Verified</h1>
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
                        <span class="detail-val cnm-text-success">Admitted &amp; Active</span>
                    </div>
                    <?php if (!empty($gstInvoice['invoice_number'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">GST Tax Invoice (SAC 999293)</span>
                        <span class="detail-val" data-no-i18n="1"><?php echo esc_html((string) $gstInvoice['invoice_number']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="cnm-u-flex cnm-u-justify-center cnm-u-flex-wrap cnm-u-gap-2">
                    <a href="<?php echo esc_url(site_url($dest['url'])); ?>" class="btn-action">
                        <?php echo esc_html($dest['label']); ?>
                    </a>
                    <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) $order['order_number']))); ?>" class="btn-secondary cnm-ml-1" id="cnmBtnDownloadTaxInvoice">
                        Download Tax Invoice
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>" class="btn-secondary cnm-ml-1">
                        View My Programs
                    </a>
                </div>

            <?php elseif ($admissionStatus === 'revoked'): ?>
                <div class="status-icon status-failed" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                </div>
                <h1 class="cnm-text-error">Order Refunded / Access Revoked</h1>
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

                <div class="cnm-u-flex cnm-u-justify-center cnm-u-flex-wrap cnm-u-gap-2">
                    <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) $order['order_number']))); ?>" class="btn-action" id="cnmBtnDownloadTaxInvoice">
                        View GST Invoice &amp; Credit Note
                    </a>
                    <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" class="btn-secondary cnm-ml-1">Refund Policy</a>
                </div>

            <?php elseif ($admissionStatus === 'failed'): ?>
                <div class="status-icon status-failed" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <h1 class="cnm-text-error">Admission Processing Pending Review</h1>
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
                        <span class="detail-val cnm-text-error"><?php echo esc_html((string) ($order['admission_error'] ?: 'Automated sync pending admin retry')); ?></span>
                    </div>
                </div>

                <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="btn-action">Back to Workspace</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>" class="btn-secondary">Contact Support</a>

            <?php else: ?>
                <div class="status-icon status-pending" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <h1 class="cnm-text-warning">Payment Awaiting Confirmation</h1>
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
    <?php cnm_enqueue_print_script('js/cnm-i18n.js', 'cnm-i18n', [], true); ?>
</body>
</html>
