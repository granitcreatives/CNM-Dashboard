<?php
/**
 * Printable / PDF-Ready Indian GST Tax Invoice & Credit Notes Template
 * Route: /checkout/invoice/{order_number}
 *
 * Complies with Rule 46 CGST Rules, 2017 (SAC 999293 — 18% GST, CGST/SGST vs IGST).
 * Supports Dark & Daylight Light Mode on screen and crisp B&W print/PDF output via @media print.
 */
if (!defined('ABSPATH')) {
    exit;
}

$uid = (int) get_current_user_id();
$htmlAttrs = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($uid)
    : 'lang="en" data-cnm-lang="en"';
$pluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$tokensVer = is_file(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') : '1.0.0';

$supplier = is_array($supplier ?? null) ? $supplier : \CNM\Dashboard\Commerce\GstInvoiceService::getSupplierProfile();
$creditNotes = is_array($creditNotes ?? null) ? $creditNotes : [];
$fmtInr = static fn (int $paise): string => '₹' . number_format($paise / 100, 2);
$invPayload = (!empty($taxInvoice['payload_json'])) ? json_decode((string) $taxInvoice['payload_json'], true) : [];
if (!is_array($invPayload)) {
    $invPayload = [];
}
?>
<!DOCTYPE html>
<html <?php echo $htmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GST Tax Invoice — <?php echo esc_html((string) ($taxInvoice['invoice_number'] ?? $order['order_number'] ?? 'CNM')); ?></title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginFile) . '?ver=' . rawurlencode($tokensVer)); ?>">
    <style>
        body { margin: 0; font-family: var(--cnm-font-sans); background: var(--cnm-surface-page); color: var(--cnm-ink-primary); padding: 24px 16px 56px; }
        .cnm-inv-actions { max-width: 860px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .cnm-inv-btn { min-height: 44px; padding: 10px 18px; border-radius: 10px; font-size: 14px; font-weight: 700; cursor: pointer; border: 1px solid var(--cnm-surface-border-strong); background: var(--cnm-surface-card); color: var(--cnm-ink-primary); text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .cnm-inv-btn-gold { background: var(--cnm-gold); color: var(--cnm-gold-ink); border-color: transparent; }
        .cnm-inv-sheet { max-width: 860px; margin: 0 auto 24px; background: var(--cnm-surface-card); border: 1px solid var(--cnm-surface-border); border-radius: 14px; padding: 32px; box-shadow: var(--cnm-shadow-md); }
        .cnm-inv-head { display: flex; justify-content: space-between; gap: 20px; border-bottom: 2px solid var(--cnm-gold); padding-bottom: 18px; margin-bottom: 22px; flex-wrap: wrap; }
        .cnm-inv-parties { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 22px; }
        .cnm-inv-box { background: var(--cnm-surface-elevated); border: 1px solid var(--cnm-surface-border); border-radius: 10px; padding: 14px 16px; font-size: 13.5px; line-height: 1.55; }
        .cnm-inv-box h2 { margin: 0 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--cnm-gold-text); }
        table.cnm-inv-table { width: 100%; border-collapse: collapse; margin: 18px 0; font-size: 13.5px; }
        table.cnm-inv-table th, table.cnm-inv-table td { padding: 11px 12px; border: 1px solid var(--cnm-surface-border); text-align: left; }
        table.cnm-inv-table th { background: var(--cnm-surface-elevated); color: var(--cnm-ink-muted); font-size: 12px; text-transform: uppercase; }
        .num { text-align: right !important; font-variant-numeric: tabular-nums; }
        .cnm-inv-totals { max-width: 360px; margin-left: auto; font-size: 14px; }
        .cnm-inv-totals-row { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid var(--cnm-surface-border); }
        .cnm-inv-totals-row.is-grand { font-size: 17px; font-weight: 800; color: var(--cnm-gold-text); border-bottom: none; padding-top: 10px; }
        .cnm-inv-foot { margin-top: 24px; padding-top: 14px; border-top: 1px solid var(--cnm-surface-border); font-size: 12px; color: var(--cnm-ink-muted); display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        @media (max-width: 680px) { .cnm-inv-parties { grid-template-columns: 1fr; } .cnm-inv-sheet { padding: 18px; } }
        @media print {
            body { background: #FFFFFF !important; color: #0F172A !important; padding: 0 !important; }
            .cnm-inv-actions { display: none !important; }
            .cnm-inv-sheet { background: #FFFFFF !important; color: #0F172A !important; border: 1px solid #CBD5E1 !important; box-shadow: none !important; page-break-after: always; }
            .cnm-inv-box, table.cnm-inv-table th { background: #F8FAFC !important; color: #0F172A !important; border-color: #CBD5E1 !important; }
            .cnm-inv-box h2, .cnm-inv-totals-row.is-grand { color: #0F172A !important; }
            table.cnm-inv-table td { border-color: #CBD5E1 !important; color: #0F172A !important; }
        }
    </style>
</head>
<body>
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-inv-actions">
        <a href="<?php echo esc_url(home_url('/checkout/result/' . rawurlencode((string) ($order['order_number'] ?? '')))); ?>" class="cnm-inv-btn">&larr; Back to Order Summary</a>
        <button type="button" class="cnm-inv-btn cnm-inv-btn-gold" onclick="window.print();">Print / Save Tax Invoice PDF</button>
    </div>

    <main id="main-content" tabindex="-1">
        <?php if (empty($taxInvoice)): ?>
            <div class="cnm-inv-sheet">
                <h1>Tax Invoice Pending</h1>
                <p style="color: var(--cnm-ink-secondary);">
                    A GST Tax Invoice will be generated automatically once payment for order <strong><?php echo esc_html((string) ($order['order_number'] ?? '')); ?></strong> is captured and verified.
                </p>
            </div>
        <?php else:
            $isIntra = ((int) $taxInvoice['igst_paise'] === 0);
            $buyerStateCode = \CNM\Dashboard\Commerce\GstInvoiceService::getStateCode((string) $taxInvoice['buyer_state']);
        ?>
            <article class="cnm-inv-sheet" aria-label="GST Tax Invoice">
                <header class="cnm-inv-head">
                    <div>
                        <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: var(--cnm-gold-text);">Tax Invoice &middot; Original for Recipient</div>
                        <h1 style="margin: 4px 0 6px; font-size: 24px;"><?php echo esc_html((string) $supplier['legal_name']); ?></h1>
                        <div style="font-size: 13px; color: var(--cnm-ink-secondary);">
                            <?php echo esc_html((string) $supplier['address']); ?><br>
                            GSTIN: <strong><?php echo esc_html((string) $supplier['gstin']); ?></strong> &middot;
                            PAN: <strong><?php echo esc_html((string) $supplier['pan']); ?></strong> &middot;
                            State: <?php echo esc_html((string) $supplier['state']); ?> (<?php echo esc_html((string) $supplier['state_code']); ?>)
                        </div>
                    </div>
                    <div style="text-align: right; font-size: 13.5px;">
                        <div><span style="color: var(--cnm-ink-muted);">Invoice No:</span> <strong class="num"><?php echo esc_html((string) $taxInvoice['invoice_number']); ?></strong></div>
                        <div><span style="color: var(--cnm-ink-muted);">Order Ref:</span> <strong class="num"><?php echo esc_html((string) $taxInvoice['order_number']); ?></strong></div>
                        <div><span style="color: var(--cnm-ink-muted);">Issued (UTC):</span> <span><?php echo esc_html((string) $taxInvoice['issued_at']); ?></span></div>
                        <div><span style="color: var(--cnm-ink-muted);">Payment Ref:</span> <span><?php echo esc_html((string) ($order['gateway_payment_id'] ?: $order['gateway_provider'])); ?></span></div>
                    </div>
                </header>

                <div class="cnm-inv-parties">
                    <div class="cnm-inv-box">
                        <h2>Billed To (Payer)</h2>
                        <strong><?php echo esc_html((string) $taxInvoice['buyer_name']); ?></strong><br>
                        Place of Supply: <?php echo esc_html((string) $taxInvoice['buyer_state']); ?> (Code: <?php echo esc_html($buyerStateCode); ?>)<br>
                        <?php if (!empty($taxInvoice['buyer_gstin'])): ?>
                            Buyer GSTIN: <strong><?php echo esc_html((string) $taxInvoice['buyer_gstin']); ?></strong><br>
                        <?php else: ?>
                            Buyer GSTIN: Unregistered / B2C<br>
                        <?php endif; ?>
                        Supply Type: <strong><?php echo $isIntra ? 'Intra-State (CGST 9% + SGST 9%)' : 'Inter-State (IGST 18%)'; ?></strong>
                    </div>

                    <div class="cnm-inv-box">
                        <h2>Enrolled Beneficiary Student</h2>
                        <strong><?php echo esc_html((string) ($invPayload['beneficiary_name'] ?? ('Student #' . (int) $taxInvoice['beneficiary_student_id']))); ?></strong><br>
                        Student Account ID: #<?php echo (int) $taxInvoice['beneficiary_student_id']; ?><br>
                        Program: <strong><?php echo esc_html(strtoupper((string) ($order['product_code'] ?? ''))); ?></strong> (<?php echo esc_html((string) ($order['offer_code'] ?? '')); ?>)<br>
                        SAC Code: <strong><?php echo esc_html((string) $taxInvoice['sac_code']); ?></strong>
                    </div>
                </div>

                <table class="cnm-inv-table">
                    <thead>
                        <tr>
                            <th>Description of Services</th>
                            <th>SAC</th>
                            <th class="num">Taxable Value</th>
                            <?php if ($isIntra): ?>
                                <th class="num">CGST (9%)</th>
                                <th class="num">SGST (9%)</th>
                            <?php else: ?>
                                <th class="num">IGST (18%)</th>
                            <?php endif; ?>
                            <th class="num">Total (INR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <strong><?php echo esc_html((string) ($invPayload['offer_title'] ?? 'CNM Online Coaching Pass (365 Days)')); ?></strong><br>
                                <span style="font-size: 12px; color: var(--cnm-ink-muted);"><?php echo esc_html((string) $supplier['sac_desc']); ?></span>
                            </td>
                            <td><?php echo esc_html((string) $taxInvoice['sac_code']); ?></td>
                            <td class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['taxable_paise'])); ?></td>
                            <?php if ($isIntra): ?>
                                <td class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['cgst_paise'])); ?></td>
                                <td class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['sgst_paise'])); ?></td>
                            <?php else: ?>
                                <td class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['igst_paise'])); ?></td>
                            <?php endif; ?>
                            <td class="num"><strong><?php echo esc_html($fmtInr((int) $taxInvoice['total_paise'])); ?></strong></td>
                        </tr>
                    </tbody>
                </table>

                <div class="cnm-inv-totals">
                    <div class="cnm-inv-totals-row">
                        <span>Taxable Value</span>
                        <span class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['taxable_paise'])); ?></span>
                    </div>
                    <?php if ($isIntra): ?>
                        <div class="cnm-inv-totals-row">
                            <span>CGST @ 9.00%</span>
                            <span class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['cgst_paise'])); ?></span>
                        </div>
                        <div class="cnm-inv-totals-row">
                            <span>SGST @ 9.00%</span>
                            <span class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['sgst_paise'])); ?></span>
                        </div>
                    <?php else: ?>
                        <div class="cnm-inv-totals-row">
                            <span>IGST @ 18.00%</span>
                            <span class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['igst_paise'])); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="cnm-inv-totals-row is-grand">
                        <span>Grand Total (Inclusive of 18% GST)</span>
                        <span class="num"><?php echo esc_html($fmtInr((int) $taxInvoice['total_paise'])); ?></span>
                    </div>
                </div>

                <footer class="cnm-inv-foot">
                    <span>Tax payable under Reverse Charge: <strong>No</strong> &middot; Computer-generated GST Tax Invoice (signature not required).</span>
                    <span>Billing Desk: <?php echo esc_html((string) $supplier['email']); ?></span>
                </footer>
            </article>

            <?php foreach ($creditNotes as $cn):
                $cnIntra = ((int) $cn['igst_paise'] === 0);
                $cnPayload = !empty($cn['payload_json']) ? json_decode((string) $cn['payload_json'], true) : [];
                $cnReason = is_array($cnPayload) ? (string) ($cnPayload['refund_reason'] ?? 'Refund / Revocation') : 'Refund / Revocation';
            ?>
                <article class="cnm-inv-sheet" style="border-color: var(--cnm-status-error);" aria-label="GST Credit Note">
                    <header class="cnm-inv-head" style="border-bottom-color: var(--cnm-status-error);">
                        <div>
                            <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: var(--cnm-status-error);">GST Credit Note (Section 34 CGST Act)</div>
                            <h2 style="margin: 4px 0 4px; font-size: 20px;"><?php echo esc_html((string) $cn['invoice_number']); ?></h2>
                            <div style="font-size: 13px; color: var(--cnm-ink-secondary);">
                                Against Original Tax Invoice: <strong><?php echo esc_html((string) ($cn['reference_invoice_number'] ?? $taxInvoice['invoice_number'])); ?></strong><br>
                                Reason: <?php echo esc_html($cnReason); ?>
                            </div>
                        </div>
                        <div style="text-align: right; font-size: 13.5px;">
                            <div>Issued (UTC): <?php echo esc_html((string) $cn['issued_at']); ?></div>
                            <div>SAC: <?php echo esc_html((string) $cn['sac_code']); ?></div>
                        </div>
                    </header>

                    <div class="cnm-inv-totals">
                        <div class="cnm-inv-totals-row">
                            <span>Credited Taxable Value</span>
                            <span class="num">-<?php echo esc_html($fmtInr((int) $cn['taxable_paise'])); ?></span>
                        </div>
                        <?php if ($cnIntra): ?>
                            <div class="cnm-inv-totals-row">
                                <span>CGST Reversal (9%)</span>
                                <span class="num">-<?php echo esc_html($fmtInr((int) $cn['cgst_paise'])); ?></span>
                            </div>
                            <div class="cnm-inv-totals-row">
                                <span>SGST Reversal (9%)</span>
                                <span class="num">-<?php echo esc_html($fmtInr((int) $cn['sgst_paise'])); ?></span>
                            </div>
                        <?php else: ?>
                            <div class="cnm-inv-totals-row">
                                <span>IGST Reversal (18%)</span>
                                <span class="num">-<?php echo esc_html($fmtInr((int) $cn['igst_paise'])); ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="cnm-inv-totals-row is-grand" style="color: var(--cnm-status-error);">
                            <span>Total Credited</span>
                            <span class="num">-<?php echo esc_html($fmtInr((int) $cn['total_paise'])); ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
