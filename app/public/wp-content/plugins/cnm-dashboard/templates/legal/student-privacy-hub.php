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
    <?php cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); ?>
    <?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
</head>
<body class="cnm-privacy-hub-page">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <div class="cnm-priv-wrap">
        <div class="cnm-priv-topbar">
            <div>
                <a href="<?php echo esc_url(home_url('/dashboard')); ?>" class="cnm-u-text-gold cnm-u-font-bold cnm-no-underline cnm-u-iflex cnm-u-items-center cnm-u-minh-44">&larr; Back to Dashboard</a>
                <h1 class="cnm-mt-1 cnm-fs-3xl">Privacy &amp; DPDP Data Rights Hub</h1>
                <p class="cnm-mt-1 cnm-fs-md cnm-u-color-muted">
                    Signed in as <strong><?php echo esc_html($user ? $user->display_name : 'User #' . $uid); ?></strong> (<?php echo esc_html($user ? $user->user_email : ''); ?>)
                </p>
            </div>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>" class="cnm-priv-btn cnm-priv-btn-ghost">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>" class="cnm-priv-btn cnm-priv-btn-ghost">Grievance Officer</a>
            </div>
        </div>

        <main id="main-content" tabindex="-1">
            <div id="cnmPrivAlert" role="alert" class="cnm-u-hidden cnm-pad-card-sm cnm-radius-md cnm-mb-4 cnm-fs-base"></div>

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
                    <div class="cnm-mb-2">
                        <label for="cnmPrivacyReqType" class="cnm-u-block cnm-fs-md cnm-u-font-semi cnm-mb-2">Request Type</label>
                        <select id="cnmPrivacyReqType" class="cnm-priv-input">
                            <option value="erasure">Account &amp; Personal Data Erasure</option>
                            <option value="correction">Personal Data Correction</option>
                        </select>
                    </div>
                    <div class="cnm-u-mb-3">
                        <label for="cnmPrivacyReqNotes" class="cnm-u-block cnm-fs-md cnm-u-font-semi cnm-mb-2">Reason / Notes (optional)</label>
                        <textarea id="cnmPrivacyReqNotes" rows="2" class="cnm-priv-textarea" placeholder="Describe your erasure or correction request..."></textarea>
                    </div>
                    <button type="button" id="cnmBtnSubmitErasure" class="cnm-priv-btn cnm-priv-btn-danger">
                        Submit DPDP Request
                    </button>
                </section>
            </div>

            <?php if (!empty($isMinor) || !empty($parentalConsent)): ?>
                <section class="cnm-priv-card cnm-u-mb-6" aria-labelledby="cnm-parental-heading">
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
                    <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-3 cnm-items-end">
                        <div>
                            <label for="cnmPcGuardianName" class="cnm-u-block cnm-fs-md cnm-u-font-semi cnm-mb-2">Guardian Name</label>
                            <input type="text" id="cnmPcGuardianName" class="cnm-priv-input" value="<?php echo esc_attr((string) ($parentalConsent['guardian_name'] ?? get_user_meta($uid, 'cnm_guardian_name', true))); ?>">
                        </div>
                        <div>
                            <label for="cnmPcGuardianEmail" class="cnm-u-block cnm-fs-md cnm-u-font-semi cnm-mb-2">Guardian Email</label>
                            <input type="email" id="cnmPcGuardianEmail" class="cnm-priv-input" value="<?php echo esc_attr((string) ($parentalConsent['guardian_email'] ?? get_user_meta($uid, 'cnm_guardian_email', true))); ?>">
                        </div>
                        <button type="button" id="cnmBtnResendParental" class="cnm-priv-btn cnm-priv-btn-gold">Send / Resend Verification Link</button>
                    </div>
                </section>
            <?php endif; ?>

            <section class="cnm-priv-card cnm-u-mb-6" aria-labelledby="cnm-consents-heading">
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
                                <tr><td colspan="4" class="cnm-u-color-muted">No consent entries logged yet.</td></tr>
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
                                <tr><td colspan="5" class="cnm-u-color-muted">No privacy requests submitted yet.</td></tr>
                            <?php else: foreach ($privacyRequests as $req):
                                $rStatus = (string) ($req['status'] ?? 'pending');
                                $rCls = $rStatus === 'completed' ? 'cnm-pill-ok' : ($rStatus === 'rejected' ? 'cnm-pill-err' : 'cnm-pill-warn');
                            ?>
                                <tr>
                                    <td>#<?php echo (int) $req['id']; ?></td>
                                    <td class="cnm-capitalize"><?php echo esc_html((string) $req['request_type']); ?></td>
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

    <?php cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false); ?>
    <script type="application/json" id="cnmPrivacyHubCfgJson"><?php echo wp_json_encode([
        'restBase'  => (string) ($restBaseUrl ?? ''),
        'restNonce' => (string) ($restNonce ?? ''),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
</body>
</html>
