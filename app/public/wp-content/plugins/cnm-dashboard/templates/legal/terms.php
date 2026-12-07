<?php
/**
 * Public Legal Page: Terms of Service (/terms)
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
    <title>Terms of Service — CNM Student Dashboard</title>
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
                <a href="<?php echo esc_url(home_url('/terms')); ?>" class="is-active">Terms of Service</a>
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/refund-policy')); ?>">Refund Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact &amp; Grievance</a>
            </div>
        </nav>

        <main id="main-content" class="cnm-legal-card" tabindex="-1">
            <h1>Terms of Service</h1>
            <p class="cnm-legal-meta">
                Effective Version: <strong><?php echo esc_html((string) ($termsVersion ?? '2026-12-v1')); ?></strong> &middot;
                Entity: <strong><?php echo esc_html((string) ($supplierName ?? 'CNM Learning Solutions Private Limited')); ?></strong>
            </p>

            <h2>1. Scope of Academic Workspace</h2>
            <p>
                The CNM Student Dashboard provides structured online preparation tools for IIT-JEE and NEET aspirants across five interlocking programs:
                <strong>RECONNECT</strong> (concept teaching), <strong>REINFORCE</strong> (problem solving &amp; drills), <strong>REFOCUS</strong> (planning, focus blocks &amp; mentorship),
                <strong>REWIRE</strong> (study mindset &amp; habit tools), and <strong>RISE</strong> (exam rehearsal &amp; score tracking).
                All diagnostic analytics, readiness indicators, and study plans are educational guidance aids and do not guarantee specific exam ranks or admission outcomes.
            </p>

            <h2>2. Eligibility &amp; Minor Learners (Under 18 Years)</h2>
            <p>
                Learners under 18 years of age may register and use the platform in accordance with Section 9 of India&rsquo;s Digital Personal Data Protection (DPDP) Act, 2023,
                subject to verifiable parental or lawful guardian consent. Parents or guardians may also purchase paid entitlements on behalf of a linked student account.
            </p>

            <h2>3. Account Integrity &amp; Non-Transferable Access</h2>
            <ul>
                <li>Each student account is strictly personal and non-transferable. Sharing credentials, scraping video/PDF materials, or redistributing proprietary test content is prohibited.</li>
                <li>Paid program passes grant finite access for the duration specified at checkout (e.g., 365 days from payment verification, tracked in UTC).</li>
                <li>7-day free trial periods automatically transition to read-only access upon expiry without recurring auto-debits; saved student progress is retained.</li>
            </ul>

            <h2>4. Pricing, Indian GST &amp; Payments</h2>
            <p>
                All commercial offers are denominated in Indian Rupees (INR) and include applicable Indian Goods and Services Tax (18% GST under SAC <strong>999293</strong> — Commercial Training and Coaching Services).
                Tax Invoices are issued sequentially upon verified payment capture via Razorpay or verified offline bank/UPI settlement.
            </p>

            <h2>5. Refunds, Disputes &amp; Entitlement Revocation</h2>
            <p>
                Refund eligibility, processing timelines, and GST Credit Note issuance are governed by our <a href="<?php echo esc_url(home_url('/refund-policy')); ?>">Refund Policy</a>.
                Upon a processed refund or payment chargeback/dispute, the associated program entitlement is automatically revoked and a GST Credit Note is issued.
            </p>

            <h2>6. Privacy &amp; Governing Law</h2>
            <p>
                Personal data handling is governed by our <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a> under India&rsquo;s DPDP Act, 2023.
                These Terms are governed by the laws of India, with exclusive jurisdiction of competent courts in Pune, <?php echo esc_html((string) ($supplierState ?? 'Maharashtra')); ?>, India.
            </p>
        </main>
    </div>
</body>
</html>
