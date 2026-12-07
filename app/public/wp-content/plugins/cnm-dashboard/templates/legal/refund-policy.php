<?php
/**
 * Public Legal Page: Refund & Cancellation Policy (/refund-policy)
 * Supports Obsidian Dark & Daylight Light Mode via cnm-design-tokens.css.
 */
if (!defined('ABSPATH')) {
    exit;
}

$uid = (int) ($currentUserId ?? get_current_user_id());
$htmlAttrs = function_exists('cnm_get_student_html_attrs')
    ? cnm_get_student_html_attrs($uid)
    : 'lang="en" data-cnm-lang="en"';
$pluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$tokensVer = is_file(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') : '1.0.0';
?>
<!DOCTYPE html>
<html <?php echo $htmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refund &amp; Cancellation Policy — CNM Student Dashboard</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginFile) . '?ver=' . rawurlencode($tokensVer)); ?>">
    <style>
        body { margin: 0; font-family: var(--cnm-font-sans); background: var(--cnm-surface-page); color: var(--cnm-ink-primary); line-height: 1.65; }
        .cnm-legal-wrap { max-width: 880px; margin: 0 auto; padding: 32px 20px 64px; }
        .cnm-legal-nav { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid var(--cnm-surface-border); }
        .cnm-legal-links { display: flex; flex-wrap: wrap; gap: 8px; }
        .cnm-legal-links a { display: inline-flex; align-items: center; min-height: 44px; padding: 6px 14px; border-radius: 999px; border: 1px solid var(--cnm-surface-border); color: var(--cnm-ink-secondary); text-decoration: none; font-size: 13px; font-weight: 600; }
        .cnm-legal-links a.is-active, .cnm-legal-links a:hover { border-color: var(--cnm-gold); color: var(--cnm-gold-text); }
        .cnm-legal-card { background: var(--cnm-surface-card); border: 1px solid var(--cnm-surface-border); border-radius: 16px; padding: 32px; }
        .cnm-legal-card h1 { margin: 0 0 8px; font-size: 28px; line-height: 1.25; }
        .cnm-legal-meta { font-size: 13px; color: var(--cnm-ink-muted); margin-bottom: 24px; }
        .cnm-legal-card h2 { margin: 26px 0 10px; font-size: 18px; color: var(--cnm-gold-text); }
        .cnm-legal-card p, .cnm-legal-card li { color: var(--cnm-ink-secondary); font-size: 15px; }
        .cnm-legal-card ul { padding-left: 20px; margin: 10px 0 16px; }
        .cnm-legal-card a { color: var(--cnm-gold-text); }
        @media (max-width: 640px) { .cnm-legal-card { padding: 20px; } }
    </style>
</head>
<body>
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-legal-wrap">
        <nav class="cnm-legal-nav" aria-label="Legal navigation">
            <a href="<?php echo esc_url($isLoggedIn ? home_url('/dashboard') : home_url('/plans')); ?>" style="color: var(--cnm-gold-text); font-weight: 700; text-decoration: none; min-height: 44px; display: inline-flex; align-items: center;">&larr; Return to CNM Portal</a>
            <div class="cnm-legal-links">
                <a href="<?php echo esc_url(home_url('/terms')); ?>">Terms of Service</a>
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/refund-policy')); ?>" class="is-active">Refund Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact &amp; Grievance</a>
            </div>
        </nav>

        <main id="main-content" class="cnm-legal-card" tabindex="-1">
            <h1>Refund &amp; Cancellation Policy</h1>
            <p class="cnm-legal-meta">
                Policy Version: <strong><?php echo esc_html((string) ($refundVersion ?? '2026-12-v1')); ?></strong> &middot;
                Entity: <strong><?php echo esc_html((string) ($supplierName ?? 'CNM Learning Solutions Private Limited')); ?></strong>
            </p>

            <h2>1. Zero-Risk 7-Day Free Trial</h2>
            <p>
                Every new student account can activate a full 7-day free trial with <strong>&#8377;0 charged today</strong> and no credit card, UPI mandate, or auto-renewal required.
                We strongly encourage students and parents to evaluate all five programs during the free trial prior to upgrading.
            </p>

            <h2>2. Paid Program Pass Refunds (7-Day Window)</h2>
            <ul>
                <li><strong>Eligible Refund Window:</strong> Refund requests submitted within <strong>7 calendar days</strong> of payment capture are eligible for a full refund, provided less than 15% of paid video lessons and downloadable PDFs have been consumed.</li>
                <li><strong>Duplicate / Erroneous Payments:</strong> Verified duplicate transactions or technical double-debits are refunded 100% automatically upon verification.</li>
                <li><strong>No Recurring Subscriptions:</strong> All CNM passes are one-time finite-term purchases (365 days); there are no hidden auto-renewals to cancel.</li>
            </ul>

            <h2>3. Refund Processing Timeline &amp; GST Credit Notes</h2>
            <ul>
                <li>Approved Razorpay refunds are initiated immediately to the original payment source (UPI, card, or net-banking) and typically reflect within <strong>5&ndash;7 business days</strong> depending on the issuing bank.</li>
                <li>Upon refund approval or gateway confirmation, a sequential Indian <strong>GST Credit Note</strong> (referencing the original SAC 999293 Tax Invoice) is generated and made available on your invoice page.</li>
                <li>Verified offline payments (UPI / NEFT / bank transfer) are refunded via NEFT/IMPS to the verified payer bank account within 7 business days.</li>
            </ul>

            <h2>4. Entitlement Revocation &amp; Payment Disputes</h2>
            <p>
                When a refund is processed or a bank chargeback/dispute is raised against a captured order, paid entitlements linked to that order are immediately revoked.
                Your previously created study logs remain protected in accordance with our <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a>.
            </p>

            <h2>5. How to Request a Refund</h2>
            <p>
                Email <a href="mailto:<?php echo esc_attr((string) ($supportEmail ?? 'support@cnmlearning.com')); ?>"><?php echo esc_html((string) ($supportEmail ?? 'support@cnmlearning.com')); ?></a>
                with your Order Reference (e.g., <code>CNM-ORD-YYYYMMDD-XXXXXXXX</code>) and registered student email, or reach us via <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact &amp; Grievance</a>.
            </p>
        </main>
    </div>
</body>
</html>
