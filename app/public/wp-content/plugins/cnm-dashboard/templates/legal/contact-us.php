<?php
/**
 * Public Legal Page: Contact Us, Support Desk & DPDP Grievance Officer (/contact-us)
 * Complies with India DPDP Act 2023 Section 13 & Consumer Protection (E-Commerce) Rules 2020.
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
    <title>Contact Us &amp; Grievance Officer — CNM Student Dashboard</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginFile) . '?ver=' . rawurlencode($tokensVer)); ?>">
    <style>
        body { margin: 0; font-family: var(--cnm-font-sans); background: var(--cnm-surface-page); color: var(--cnm-ink-primary); line-height: 1.65; }
        .cnm-legal-wrap { max-width: 880px; margin: 0 auto; padding: 32px 20px 64px; }
        .cnm-legal-nav { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid var(--cnm-surface-border); }
        .cnm-legal-links { display: flex; flex-wrap: wrap; gap: 8px; }
        .cnm-legal-links a { display: inline-flex; align-items: center; min-height: 44px; padding: 6px 14px; border-radius: 999px; border: 1px solid var(--cnm-surface-border); color: var(--cnm-ink-secondary); text-decoration: none; font-size: 13px; font-weight: 600; }
        .cnm-legal-links a.is-active, .cnm-legal-links a:hover { border-color: var(--cnm-gold); color: var(--cnm-gold-text); }
        .cnm-legal-card { background: var(--cnm-surface-card); border: 1px solid var(--cnm-surface-border); border-radius: 16px; padding: 32px; }
        .cnm-contact-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 22px; }
        .cnm-contact-box { background: var(--cnm-surface-elevated); border: 1px solid var(--cnm-surface-border); border-radius: 12px; padding: 20px; }
        .cnm-contact-box h2 { margin: 0 0 10px; font-size: 17px; color: var(--cnm-gold-text); }
        .cnm-contact-box p { margin: 6px 0; font-size: 14.5px; color: var(--cnm-ink-secondary); }
        .cnm-contact-box a { color: var(--cnm-gold-text); font-weight: 600; }
        @media (max-width: 720px) { .cnm-contact-grid { grid-template-columns: 1fr; } .cnm-legal-card { padding: 20px; } }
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
                <a href="<?php echo esc_url(home_url('/refund-policy')); ?>">Refund Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>" class="is-active">Contact &amp; Grievance</a>
            </div>
        </nav>

        <main id="main-content" class="cnm-legal-card" tabindex="-1">
            <h1 style="margin: 0 0 8px; font-size: 28px;">Contact Us &amp; DPDP Grievance Redressal</h1>
            <p style="color: var(--cnm-ink-secondary); font-size: 15px;">
                Reach our academic support team, billing desk, or designated Data Protection &amp; Grievance Officer under India&rsquo;s DPDP Act, 2023.
            </p>

            <div class="cnm-contact-grid">
                <section class="cnm-contact-box" aria-labelledby="cnm-grievance-heading">
                    <h2 id="cnm-grievance-heading">DPDP Grievance &amp; Data Protection Officer</h2>
                    <p><strong>Officer:</strong> <?php echo esc_html((string) ($grievanceOfficer ?? 'Data Protection & Grievance Officer, CNM Learning')); ?></p>
                    <p><strong>Email:</strong> <a href="mailto:<?php echo esc_attr((string) ($grievanceEmail ?? 'privacy@cnmlearning.com')); ?>"><?php echo esc_html((string) ($grievanceEmail ?? 'privacy@cnmlearning.com')); ?></a></p>
                    <p><strong>Response SLA:</strong> Acknowledgement within 24 hours; resolution within 72 hours for DPDP access, parental consent, correction, and erasure requests.</p>
                    <p><a href="<?php echo esc_url(home_url('/dashboard/privacy')); ?>">Open Student Privacy Hub &rarr;</a></p>
                </section>

                <section class="cnm-contact-box" aria-labelledby="cnm-support-heading">
                    <h2 id="cnm-support-heading">Student Support &amp; Billing Desk</h2>
                    <p><strong>Support Email:</strong> <a href="mailto:<?php echo esc_attr((string) ($supportEmail ?? 'support@cnmlearning.com')); ?>"><?php echo esc_html((string) ($supportEmail ?? 'support@cnmlearning.com')); ?></a></p>
                    <p><strong>Hours:</strong> Monday &ndash; Saturday, 9:00 AM &ndash; 7:00 PM IST</p>
                    <p><strong>Billing &amp; GST Invoices:</strong> Quote your <code>CNM-ORD-...</code> reference for GST invoice updates, offline UPI/NEFT verification, or refund assistance.</p>
                </section>

                <section class="cnm-contact-box" style="grid-column: 1 / -1;" aria-labelledby="cnm-entity-heading">
                    <h2 id="cnm-entity-heading">Registered Entity &amp; Tax Particulars</h2>
                    <p><strong>Legal Entity:</strong> <?php echo esc_html((string) ($supplierName ?? 'CNM Learning Solutions Private Limited')); ?></p>
                    <p><strong>Registered Address:</strong> <?php echo esc_html((string) ($supplierAddress ?? 'Suite 402, Knowledge Park, Baner Road, Pune, Maharashtra 411045, India')); ?></p>
                    <p><strong>GSTIN:</strong> <code><?php echo esc_html((string) ($supplierGstin ?? '27AABCC1234D1Z5')); ?></code> &middot; <strong>Place of Supply (Home State):</strong> <?php echo esc_html((string) ($supplierState ?? 'Maharashtra')); ?> &middot; <strong>SAC:</strong> <code>999293</code></p>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
