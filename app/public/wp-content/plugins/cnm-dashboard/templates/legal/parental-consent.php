<?php
/**
 * Public Verifiable Parental Consent Page (/parental-consent/{token})
 * India DPDP Act 2023 Section 9 — 72-hour cryptographically hashed guardian verification.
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
$status = is_array($record ?? null) ? (string) ($record['status'] ?? '') : 'invalid';
?>
<!DOCTYPE html>
<html <?php echo $htmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifiable Parental Consent (DPDP Act 2023) — CNM Student Dashboard</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginFile) . '?ver=' . rawurlencode($tokensVer)); ?>">
    <style>
        body { margin: 0; font-family: var(--cnm-font-sans); background: var(--cnm-surface-page); color: var(--cnm-ink-primary); min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px 16px; line-height: 1.6; }
        .cnm-pc-card { max-width: 620px; width: 100%; background: var(--cnm-surface-card); border: 1px solid var(--cnm-surface-border); border-radius: 16px; padding: 32px; box-shadow: var(--cnm-shadow-md); }
        .cnm-pc-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; background: var(--cnm-status-info-bg); color: var(--cnm-status-info); margin-bottom: 12px; }
        .cnm-pc-details { background: var(--cnm-surface-elevated); border: 1px solid var(--cnm-surface-border); border-radius: 12px; padding: 16px 18px; margin: 18px 0; font-size: 14px; }
        .cnm-pc-row { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; border-bottom: 1px solid var(--cnm-surface-border); }
        .cnm-pc-row:last-child { border-bottom: none; }
        .cnm-pc-alert { padding: 14px 16px; border-radius: 10px; font-size: 14px; margin-bottom: 18px; }
        .cnm-pc-alert-ok { background: var(--cnm-status-success-bg); border: 1px solid var(--cnm-status-success); color: var(--cnm-status-success); }
        .cnm-pc-alert-err { background: var(--cnm-status-error-bg); border: 1px solid var(--cnm-status-error); color: var(--cnm-status-error); }
        .cnm-pc-alert-warn { background: var(--cnm-status-warning-bg); border: 1px solid var(--cnm-status-warning); color: var(--cnm-status-warning); }
        .cnm-pc-btn-row { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 18px; }
        .cnm-pc-btn { min-height: 44px; padding: 10px 20px; border-radius: 10px; font-size: 14px; font-weight: 700; cursor: pointer; border: 1px solid transparent; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; }
        .cnm-pc-btn-primary { background: var(--cnm-gold); color: var(--cnm-gold-ink); }
        .cnm-pc-btn-danger { background: transparent; border-color: var(--cnm-status-error); color: var(--cnm-status-error); }
        .cnm-pc-btn-secondary { background: var(--cnm-surface-elevated); border-color: var(--cnm-surface-border-strong); color: var(--cnm-ink-primary); }
    </style>
</head>
<body>
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <main id="main-content" class="cnm-pc-card" tabindex="-1">
        <span class="cnm-pc-badge">India DPDP Act 2023 &middot; Section 9</span>
        <h1 style="margin: 0 0 8px; font-size: 24px;">Verifiable Parental Consent</h1>
        <p style="margin: 0 0 18px; color: var(--cnm-ink-secondary); font-size: 14.5px;">
            CNM Student Dashboard requires explicit consent from a Parent or Lawful Guardian before processing personal academic data of learners under 18 years of age.
        </p>

        <?php if (!empty($error)): ?>
            <div class="cnm-pc-alert cnm-pc-alert-err" role="alert"><?php echo esc_html((string) $error); ?></div>
        <?php endif; ?>

        <?php if (!$record): ?>
            <div class="cnm-pc-alert cnm-pc-alert-err" role="alert">
                <strong>Invalid Verification Link:</strong> This parental consent token was not recognized. Please ask the student to resend a fresh consent email from their Privacy Hub.
            </div>
            <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" class="cnm-pc-btn cnm-pc-btn-secondary">Read Privacy Policy</a>
        <?php else: ?>
            <div class="cnm-pc-details">
                <div class="cnm-pc-row">
                    <span style="color: var(--cnm-ink-muted);">Student Name</span>
                    <strong><?php echo esc_html((string) $studentName); ?></strong>
                </div>
                <div class="cnm-pc-row">
                    <span style="color: var(--cnm-ink-muted);">Declared Date of Birth</span>
                    <strong><?php echo esc_html((string) $record['student_dob']); ?></strong>
                </div>
                <div class="cnm-pc-row">
                    <span style="color: var(--cnm-ink-muted);">Guardian Declared</span>
                    <strong><?php echo esc_html((string) $record['guardian_name']); ?> (<?php echo esc_html((string) $record['guardian_email']); ?>)</strong>
                </div>
                <div class="cnm-pc-row">
                    <span style="color: var(--cnm-ink-muted);">Consent Status</span>
                    <strong style="text-transform: uppercase;"><?php echo esc_html($status); ?></strong>
                </div>
                <div class="cnm-pc-row">
                    <span style="color: var(--cnm-ink-muted);">Link Validity (UTC)</span>
                    <span><?php echo esc_html((string) $record['expires_at']); ?></span>
                </div>
            </div>

            <?php if ($status === 'verified'): ?>
                <div class="cnm-pc-alert cnm-pc-alert-ok" role="status">
                    <strong>Consent Verified:</strong> Parental consent was recorded on <?php echo esc_html((string) ($record['verified_at'] ?: gmdate('Y-m-d H:i:s'))); ?> UTC. You may also revoke consent below at any time.
                </div>
                <form method="POST" action="<?php echo esc_url(home_url('/parental-consent/' . rawurlencode((string) $rawToken))); ?>">
                    <?php wp_nonce_field('cnm_parental_consent_action', 'cnm_parental_consent_nonce'); ?>
                    <input type="hidden" name="decision" value="revoke">
                    <div class="cnm-pc-btn-row">
                        <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" class="cnm-pc-btn cnm-pc-btn-secondary">View Privacy Policy</a>
                        <button type="submit" class="cnm-pc-btn cnm-pc-btn-danger">Withdraw / Revoke Consent</button>
                    </div>
                </form>
            <?php elseif ($status === 'revoked'): ?>
                <div class="cnm-pc-alert cnm-pc-alert-warn" role="status">
                    <strong>Consent Declined / Revoked:</strong> Parental consent has been recorded as revoked. To re-enable later, the student may issue a fresh parental consent request from <a href="<?php echo esc_url(home_url('/dashboard/privacy')); ?>" style="color: inherit;">/dashboard/privacy</a>.
                </div>
            <?php elseif ($status === 'expired'): ?>
                <div class="cnm-pc-alert cnm-pc-alert-warn" role="alert">
                    <strong>Link Expired:</strong> This 72-hour verification window has elapsed. Please ask the student to send a new link from their Privacy Hub.
                </div>
            <?php else: ?>
                <form method="POST" action="<?php echo esc_url(home_url('/parental-consent/' . rawurlencode((string) $rawToken))); ?>">
                    <?php wp_nonce_field('cnm_parental_consent_action', 'cnm_parental_consent_nonce'); ?>
                    <label for="guardian-confirm-box" style="display: flex; align-items: flex-start; gap: 10px; font-size: 13.5px; color: var(--cnm-ink-secondary); margin: 12px 0; cursor: pointer;">
                        <input type="checkbox" id="guardian-confirm-box" name="guardian_confirm" value="1" required style="margin-top: 3px; width: 18px; height: 18px; flex-shrink: 0;">
                        <span>
                            I confirm that I am the Parent or Lawful Guardian of <strong><?php echo esc_html((string) $studentName); ?></strong> and grant verifiable consent under the India DPDP Act, 2023 for their educational use of CNM Student Dashboard in accordance with the
                            <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--cnm-gold-text);">Privacy Policy</a>.
                        </span>
                    </label>
                    <div class="cnm-pc-btn-row">
                        <button type="submit" name="decision" value="verify" class="cnm-pc-btn cnm-pc-btn-primary">Approve &amp; Verify Consent</button>
                        <button type="submit" name="decision" value="revoke" formnovalidate class="cnm-pc-btn cnm-pc-btn-danger">Decline Consent</button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
