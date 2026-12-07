<?php
/**
 * Public Legal Page: Privacy Policy — India DPDP Act 2023 (/privacy-policy)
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
    <title>Privacy Policy (India DPDP Act 2023) — CNM Student Dashboard</title>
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
        .cnm-dpdp-callout { margin: 18px 0; padding: 16px 18px; border-radius: 12px; background: var(--cnm-surface-elevated); border: 1px solid var(--cnm-surface-border-strong); }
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
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" class="is-active">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/refund-policy')); ?>">Refund Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact &amp; Grievance</a>
            </div>
        </nav>

        <main id="main-content" class="cnm-legal-card" tabindex="-1">
            <h1>Privacy Policy (India DPDP Act, 2023)</h1>
            <p class="cnm-legal-meta">
                Policy Version: <strong><?php echo esc_html((string) ($policyVersion ?? '2026-12-v1')); ?></strong> &middot;
                Data Fiduciary: <strong><?php echo esc_html((string) ($supplierName ?? 'CNM Learning Solutions Private Limited')); ?></strong>
            </p>

            <div class="cnm-dpdp-callout">
                <strong>Self-Service Data Principal Controls:</strong>
                Signed-in users can view their consent history, download a complete JSON copy of their personal data, or submit an erasure/correction request directly in the
                <a href="<?php echo esc_url(home_url('/dashboard/privacy')); ?>"><strong>CNM Privacy Hub (/dashboard/privacy)</strong></a>.
            </div>

            <h2>1. Personal Data We Collect &amp; Specified Purpose</h2>
            <ul>
                <li><strong>Account &amp; Academic Profile:</strong> Full name, email address, Indian mobile number, date of birth (for age verification), target exam (JEE/NEET), class level, and study preferences.</li>
                <li><strong>Learning &amp; Study Records:</strong> Focus block durations, planner tasks, checkpoint answers, test scores, mock autopsies, lecture bookmarks, and academic doubts.</li>
                <li><strong>Private Mindset Reflections (REWIRE):</strong> Private study reflections and mindset entries are protected with authenticated <strong>AES-256-GCM</strong> encryption at rest and are excluded from parent/observer views by default.</li>
                <li><strong>Billing &amp; Statutory GST Records:</strong> Buyer name, state/place of supply, optional GSTIN, order reference, and Razorpay transaction IDs (we never store raw card numbers, CVV, or UPI PINs).</li>
            </ul>

            <h2>2. Children&rsquo;s Data &amp; Verifiable Parental Consent (DPDP Section 9)</h2>
            <p>
                Under Section 2(f) and Section 9 of the Digital Personal Data Protection Act, 2023, any learner below 18 years of age is classified as a child.
                During registration, we capture Date of Birth and dispatch a time-bound (72-hour), cryptographically hashed verification link to the declared Parent or Lawful Guardian.
                We strictly prohibit behavioral advertising, cross-site tracking, or detrimental profiling of minor learners.
            </p>

            <h2>3. Security Safeguards</h2>
            <ul>
                <li>Sensitive student psychological reflections use authenticated <strong>AES-256-GCM</strong> encryption with server-side secret keys.</li>
                <li>Parental consent verification tokens are stored exclusively as <strong>SHA-256 hashes</strong>; consent audit IP/User-Agent signals are salted and SHA-256 hashed.</li>
                <li>Strict role-based access controls isolate student, parent, mentor, and administrator views.</li>
            </ul>

            <h2>4. Data Retention &amp; Statutory GST Carve-Out</h2>
            <p>
                Upon account deletion or an approved erasure request, all personal profile, psychological, behavioral, doubt, and study progress records across our platform tables are permanently deleted.
                To comply with statutory tax retention mandates under Section 36 of the Central Goods and Services Tax (CGST) Act, 2017 (minimum 6 years), commercial order records and GST Tax Invoices / Credit Notes are <strong>anonymized</strong> (stripping name, email, phone, and GSTIN) while retaining numeric tax ledger totals.
            </p>

            <h2>5. Your Rights Under the DPDP Act, 2023</h2>
            <ul>
                <li><strong>Right to Access (Section 11):</strong> Download a machine-readable JSON export of your personal data anytime from <a href="<?php echo esc_url(home_url('/dashboard/privacy')); ?>">/dashboard/privacy</a>.</li>
                <li><strong>Right to Correction &amp; Erasure (Section 12):</strong> Correct profile details or request erasure via the Privacy Hub.</li>
                <li><strong>Right to Withdraw Consent:</strong> Guardians or adult learners may withdraw optional consents at any time.</li>
                <li><strong>Right to Grievance Redressal (Section 13):</strong> Contact our Data Protection &amp; Grievance Officer at
                    <a href="mailto:<?php echo esc_attr((string) ($grievanceEmail ?? 'privacy@cnmlearning.com')); ?>"><?php echo esc_html((string) ($grievanceEmail ?? 'privacy@cnmlearning.com')); ?></a>
                    or visit <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact &amp; Grievance</a>.
                </li>
            </ul>
        </main>
    </div>
</body>
</html>
