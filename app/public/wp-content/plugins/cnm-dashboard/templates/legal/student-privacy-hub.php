<?php
/**
 * Authenticated Student / User Privacy Hub (/dashboard/privacy)
 * India DPDP Act 2023 Self-Service Portal:
 * - Download Complete JSON Personal Data Export (Section 11)
 * - Submit Data Erasure / Correction Request (Section 12)
 * - Inspect & Resend Minor Parental Consent (Section 9)
 * - Audit Immutable Consent Ledger History
 *
 * Uses cnm-design-tokens.css + window.CNMUI (zero native alert/confirm/prompt).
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
$uiVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') : '1.0.0';
$consents = is_array($consents ?? null) ? $consents : [];
$privacyRequests = is_array($privacyRequests ?? null) ? $privacyRequests : [];
?>
<!DOCTYPE html>
<html <?php echo $htmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Privacy &amp; DPDP Data Hub — CNM Student Dashboard</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginFile) . '?ver=' . rawurlencode($tokensVer)); ?>">
    <style>
        body { margin: 0; font-family: var(--cnm-font-sans); background: var(--cnm-surface-page); color: var(--cnm-ink-primary); line-height: 1.6; }
        .cnm-priv-wrap { max-width: 1020px; margin: 0 auto; padding: 28px 20px 64px; }
        .cnm-priv-topbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid var(--cnm-surface-border); }
        .cnm-priv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 24px; }
        .cnm-priv-card { background: var(--cnm-surface-card); border: 1px solid var(--cnm-surface-border); border-radius: 14px; padding: 24px; }
        .cnm-priv-card h2 { margin: 0 0 8px; font-size: 18px; color: var(--cnm-gold-text); }
        .cnm-priv-card p { margin: 0 0 14px; font-size: 14px; color: var(--cnm-ink-secondary); }
        .cnm-priv-btn { min-height: 44px; padding: 10px 18px; border-radius: 10px; font-size: 14px; font-weight: 700; cursor: pointer; border: 1px solid transparent; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .cnm-priv-btn-gold { background: var(--cnm-gold); color: var(--cnm-gold-ink); }
        .cnm-priv-btn-danger { background: var(--cnm-danger-bg); color: var(--cnm-danger-ink); }
        .cnm-priv-btn-ghost { background: var(--cnm-surface-elevated); border-color: var(--cnm-surface-border-strong); color: var(--cnm-ink-primary); }
        .cnm-priv-input, .cnm-priv-textarea { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--cnm-surface-border-strong); background: var(--cnm-surface-input); color: var(--cnm-ink-primary); font-family: inherit; font-size: 14px; }
        .cnm-priv-table-wrap { overflow-x: auto; }
        table.cnm-priv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        table.cnm-priv-table th, table.cnm-priv-table td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--cnm-surface-border); }
        table.cnm-priv-table th { color: var(--cnm-ink-muted); font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; }
        .cnm-pill { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .cnm-pill-ok { background: var(--cnm-status-success-bg); color: var(--cnm-status-success); }
        .cnm-pill-warn { background: var(--cnm-status-warning-bg); color: var(--cnm-status-warning); }
        .cnm-pill-err { background: var(--cnm-status-error-bg); color: var(--cnm-status-error); }
        @media (max-width: 768px) { .cnm-priv-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-priv-wrap">
        <div class="cnm-priv-topbar">
            <div>
                <a href="<?php echo esc_url(home_url('/dashboard')); ?>" style="color: var(--cnm-gold-text); font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; min-height: 44px;">&larr; Back to Dashboard</a>
                <h1 style="margin: 4px 0 0; font-size: 26px;">Privacy &amp; DPDP Data Rights Hub</h1>
                <p style="margin: 4px 0 0; font-size: 13.5px; color: var(--cnm-ink-muted);">
                    Signed in as <strong><?php echo esc_html($user ? $user->display_name : 'User #' . $uid); ?></strong> (<?php echo esc_html($user ? $user->user_email : ''); ?>)
                </p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" class="cnm-priv-btn cnm-priv-btn-ghost">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>" class="cnm-priv-btn cnm-priv-btn-ghost">Grievance Officer</a>
            </div>
        </div>

        <main id="main-content" tabindex="-1">
            <div id="cnmPrivAlert" role="alert" style="display: none; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 14px;"></div>

            <div class="cnm-priv-grid">
                <section class="cnm-priv-card" aria-labelledby="cnm-export-heading">
                    <h2 id="cnm-export-heading">1. Export My Personal Data (JSON)</h2>
                    <p>
                        Exercise your Right to Access Personal Data under Section 11 of India&rsquo;s DPDP Act, 2023.
                        Download a structured JSON archive containing your profile, consent ledger, orders, GST invoices, study metrics, and decrypted mindset entries.
                    </p>
                    <button type="button" id="cnmBtnExportJson" class="cnm-priv-btn cnm-priv-btn-gold">
                        Download Personal Data JSON
                    </button>
                </section>

                <section class="cnm-priv-card" aria-labelledby="cnm-erasure-heading">
                    <h2 id="cnm-erasure-heading">2. Request Data Erasure or Correction</h2>
                    <p>
                        Under Section 12 of the DPDP Act, 2023, you may request account/data erasure or correction.
                        Statutory GST invoices &amp; orders are anonymized to meet 6-year CGST Act tax audit rules; all personal study &amp; mindset rows are deleted.
                    </p>
                    <div style="margin-bottom: 10px;">
                        <label for="cnmPrivacyReqType" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px;">Request Type</label>
                        <select id="cnmPrivacyReqType" class="cnm-priv-input">
                            <option value="erasure">Account &amp; Personal Data Erasure</option>
                            <option value="correction">Personal Data Correction</option>
                        </select>
                    </div>
                    <div style="margin-bottom: 12px;">
                        <label for="cnmPrivacyReqNotes" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px;">Reason / Notes (optional)</label>
                        <textarea id="cnmPrivacyReqNotes" rows="2" class="cnm-priv-textarea" placeholder="Describe your erasure or correction request..."></textarea>
                    </div>
                    <button type="button" id="cnmBtnSubmitErasure" class="cnm-priv-btn cnm-priv-btn-danger">
                        Submit DPDP Request
                    </button>
                </section>
            </div>

            <?php if (!empty($isMinor) || !empty($parentalConsent)): ?>
                <section class="cnm-priv-card" style="margin-bottom: 24px;" aria-labelledby="cnm-parental-heading">
                    <h2 id="cnm-parental-heading">Minor Account &amp; Verifiable Parental Consent (DPDP Section 9)</h2>
                    <?php if (!empty($parentalConsent)):
                        $pcStatus = (string) ($parentalConsent['status'] ?? 'pending');
                        $pillCls = $pcStatus === 'verified' ? 'cnm-pill-ok' : ($pcStatus === 'revoked' ? 'cnm-pill-err' : 'cnm-pill-warn');
                    ?>
                        <p>
                            Guardian: <strong><?php echo esc_html((string) $parentalConsent['guardian_name']); ?></strong> (<?php echo esc_html((string) $parentalConsent['guardian_email']); ?>)
                            &middot; Status: <span class="cnm-pill <?php echo esc_attr($pillCls); ?>"><?php echo esc_html($pcStatus); ?></span>
                            <?php if (!empty($parentalConsent['verified_at'])): ?>
                                &middot; Verified: <?php echo esc_html((string) $parentalConsent['verified_at']); ?> UTC
                            <?php endif; ?>
                        </p>
                    <?php else: ?>
                        <p>Your Date of Birth indicates you are under 18. Please send a 72-hour verifiable consent link to your Parent or Lawful Guardian.</p>
                    <?php endif; ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end;">
                        <div>
                            <label for="cnmPcGuardianName" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px;">Guardian Name</label>
                            <input type="text" id="cnmPcGuardianName" class="cnm-priv-input" value="<?php echo esc_attr((string) ($parentalConsent['guardian_name'] ?? get_user_meta($uid, 'cnm_guardian_name', true))); ?>">
                        </div>
                        <div>
                            <label for="cnmPcGuardianEmail" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px;">Guardian Email</label>
                            <input type="email" id="cnmPcGuardianEmail" class="cnm-priv-input" value="<?php echo esc_attr((string) ($parentalConsent['guardian_email'] ?? get_user_meta($uid, 'cnm_guardian_email', true))); ?>">
                        </div>
                        <button type="button" id="cnmBtnResendParental" class="cnm-priv-btn cnm-priv-btn-gold">Send / Resend Verification Link</button>
                    </div>
                </section>
            <?php endif; ?>

            <section class="cnm-priv-card" style="margin-bottom: 24px;" aria-labelledby="cnm-consents-heading">
                <h2 id="cnm-consents-heading">Consent Ledger History</h2>
                <div class="cnm-priv-table-wrap">
                    <table class="cnm-priv-table">
                        <thead>
                            <tr>
                                <th>Consent Type</th>
                                <th>Policy Version</th>
                                <th>Status</th>
                                <th>Recorded (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($consents)): ?>
                                <tr><td colspan="4" style="color: var(--cnm-ink-muted);">No consent entries logged yet.</td></tr>
                            <?php else: foreach ($consents as $c): ?>
                                <tr>
                                    <td><code><?php echo esc_html((string) $c['consent_type']); ?></code></td>
                                    <td><?php echo esc_html((string) $c['policy_version']); ?></td>
                                    <td>
                                        <span class="cnm-pill <?php echo !empty($c['accepted']) ? 'cnm-pill-ok' : 'cnm-pill-err'; ?>">
                                            <?php echo !empty($c['accepted']) ? 'Accepted' : 'Withdrawn'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo esc_html((string) $c['created_at']); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="cnm-priv-card" aria-labelledby="cnm-requests-heading">
                <h2 id="cnm-requests-heading">My Privacy &amp; Erasure Requests</h2>
                <div class="cnm-priv-table-wrap">
                    <table class="cnm-priv-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Request Type</th>
                                <th>Status</th>
                                <th>Notes</th>
                                <th>Submitted (UTC)</th>
                            </tr>
                        </thead>
                        <tbody id="cnmPrivacyRequestsBody">
                            <?php if (empty($privacyRequests)): ?>
                                <tr><td colspan="5" style="color: var(--cnm-ink-muted);">No privacy requests submitted yet.</td></tr>
                            <?php else: foreach ($privacyRequests as $req):
                                $rStatus = (string) ($req['status'] ?? 'pending');
                                $rCls = $rStatus === 'completed' ? 'cnm-pill-ok' : ($rStatus === 'rejected' ? 'cnm-pill-err' : 'cnm-pill-warn');
                            ?>
                                <tr>
                                    <td>#<?php echo (int) $req['id']; ?></td>
                                    <td style="text-transform: capitalize;"><?php echo esc_html((string) $req['request_type']); ?></td>
                                    <td><span class="cnm-pill <?php echo esc_attr($rCls); ?>"><?php echo esc_html($rStatus); ?></span></td>
                                    <td><?php echo esc_html((string) ($req['notes'] ?: '—')); ?></td>
                                    <td><?php echo esc_html((string) $req['created_at']); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-ui-primitives.js', $pluginFile) . '?ver=' . rawurlencode($uiVer)); ?>"></script>
    <script>
        (function () {
            const restBase = <?php echo wp_json_encode((string) ($restBaseUrl ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            const restNonce = <?php echo wp_json_encode((string) ($restNonce ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            function notify(msg, tone) {
                if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                    window.CNMUI.toast(msg, tone || 'info');
                }
                const box = document.getElementById('cnmPrivAlert');
                if (box) {
                    box.textContent = msg;
                    box.style.display = 'block';
                    box.style.background = tone === 'error' ? 'var(--cnm-status-error-bg)' : 'var(--cnm-status-success-bg)';
                    box.style.color = tone === 'error' ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)';
                    box.style.border = '1px solid ' + (tone === 'error' ? 'var(--cnm-status-error)' : 'var(--cnm-status-success)');
                }
            }

            const btnExport = document.getElementById('cnmBtnExportJson');
            if (btnExport) {
                btnExport.addEventListener('click', async function () {
                    btnExport.disabled = true;
                    try {
                        const res = await fetch(restBase + '/export', {
                            method: 'GET',
                            headers: { 'X-WP-Nonce': restNonce }
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            notify(data.error || 'Could not export personal data.', 'error');
                            return;
                        }
                        const blob = new Blob([JSON.stringify(data.export, null, 2)], { type: 'application/json;charset=utf-8;' });
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = 'cnm-dpdp-personal-data-export.json';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        URL.revokeObjectURL(url);
                        notify('Personal data JSON archive downloaded.', 'success');
                    } catch (e) {
                        notify('Network error exporting personal data.', 'error');
                    } finally {
                        btnExport.disabled = false;
                    }
                });
            }

            const btnErasure = document.getElementById('cnmBtnSubmitErasure');
            if (btnErasure) {
                btnErasure.addEventListener('click', async function () {
                    const reqType = (document.getElementById('cnmPrivacyReqType')?.value || 'erasure');
                    const notes = (document.getElementById('cnmPrivacyReqNotes')?.value || '').trim();
                    const confirmText = reqType === 'erasure'
                        ? 'Submit an official DPDP Data Erasure request? Our Data Protection Officer will process deletion of personal records (anonymizing statutory GST tax invoices) within 72 hours.'
                        : 'Submit a DPDP Data Correction request to our Data Protection Officer?';

                    const ok = (window.CNMUI && typeof window.CNMUI.confirm === 'function')
                        ? await window.CNMUI.confirm(confirmText, { title: 'Confirm DPDP Privacy Request', confirmText: 'Submit Request', cancelText: 'Cancel', tone: reqType === 'erasure' ? 'danger' : 'info' })
                        : true;
                    if (!ok) return;

                    btnErasure.disabled = true;
                    try {
                        const res = await fetch(restBase + '/erasure-request', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify({ request_type: reqType, notes: notes })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            notify(data.message || 'Privacy request submitted.', 'success');
                            setTimeout(() => window.location.reload(), 900);
                        } else {
                            notify(data.error || 'Could not submit privacy request.', 'error');
                        }
                    } catch (e) {
                        notify('Network error submitting privacy request.', 'error');
                    } finally {
                        btnErasure.disabled = false;
                    }
                });
            }

            const btnResend = document.getElementById('cnmBtnResendParental');
            if (btnResend) {
                btnResend.addEventListener('click', async function () {
                    const gName = (document.getElementById('cnmPcGuardianName')?.value || '').trim();
                    const gEmail = (document.getElementById('cnmPcGuardianEmail')?.value || '').trim();
                    btnResend.disabled = true;
                    try {
                        const res = await fetch(restBase + '/parental-consent/resend', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify({ guardian_name: gName, guardian_email: gEmail })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            notify(data.message || 'Verification link sent.', 'success');
                            setTimeout(() => window.location.reload(), 900);
                        } else {
                            notify(data.error || 'Could not send verification link.', 'error');
                        }
                    } catch (e) {
                        notify('Network error dispatching verification link.', 'error');
                    } finally {
                        btnResend.disabled = false;
                    }
                });
            }
        })();
    </script>
</body>
</html>
