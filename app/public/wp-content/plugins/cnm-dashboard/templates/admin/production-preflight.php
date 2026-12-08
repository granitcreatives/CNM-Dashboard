<?php
/**
 * Admin OS Console: Live 28-Check Production Launch Preflight (`/admin/preflight`)
 *
 * Displays grouped Green/Amber/Red operational readiness cards across all 8 domains:
 * database, commerce, legal_gst, media, messaging, auth_crypto, operations, runtime.
 * Supports live REST refresh (`GET /wp-json/cnm-dashboard/v1/ops/preflight`),
 * Obsidian Dark & Alabaster Light Mode (`--cnm-os-*` tokens, WCAG AA contrast),
 * 1-click placeholder-only `wp-config.php` missing-constants generator (zero secrets),
 * and copyable `wp cnm preflight --strict` & Linux crontab snippets.
 *
 * @var array<string, mixed>      $scorecard
 * @var array<string, mixed>|null $assetStats
 * @var string                    $missingConfigSnippet
 * @var string                    $preflightRestUrl
 * @var string                    $restNonce
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\App\Controllers\OpsHealthController;
use CNM\Dashboard\Services\Assets\AssetManifest;
use CNM\Dashboard\Services\Ops\ErrorReportingService;
use CNM\Dashboard\Services\Ops\OpsAlertService;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;

$activeTab = 'preflight';
include __DIR__ . '/nav-header.php';
cnm_enqueue_print_style('css/admin-governance.css', 'cnm-admin-governance');

if (empty($scorecard) || !is_array($scorecard)) {
    $scorecard = (new ProductionPreflightService())->evaluatePreflight();
}
if (!isset($opsAlerts) || !is_array($opsAlerts)) {
    $opsAlerts = (new OpsAlertService())->evaluateAlerts();
}
if (!isset($errorMonitor) || !is_array($errorMonitor)) {
    $errorMonitor = (new ErrorReportingService())->getDiagnosticsSummary(5);
}
if (!isset($assetStats)) {
    $assetStats = class_exists(AssetManifest::class) ? AssetManifest::getStats() : null;
}
if (empty($missingConfigSnippet) || !is_string($missingConfigSnippet)) {
    $missingConfigSnippet = OpsHealthController::buildMissingWpConfigSnippet($scorecard);
}

$restUrl = !empty($preflightRestUrl)
    ? (string) $preflightRestUrl
    : (function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/preflight') : '/wp-json/cnm-dashboard/v1/ops/preflight');
$nonce = !empty($restNonce)
    ? (string) $restNonce
    : (function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '');

$groupCatalog = [
    'database'    => ['title' => 'Database & Schema Parity', 'subtitle' => 'MySQL connectivity & TableInstaller schema sync'],
    'commerce'    => ['title' => 'Commerce & Razorpay', 'subtitle' => 'Live/test gateway mode, API credentials & webhook HMAC'],
    'legal_gst'   => ['title' => 'Indian 18% GST & Legal', 'subtitle' => 'Supplier state, 15-char GSTIN & registered entity name'],
    'media'       => ['title' => 'Media CDN & Signed HLS', 'subtitle' => 'Cloudflare Stream / Bunny Stream / S3 HLS signing'],
    'messaging'   => ['title' => 'WhatsApp & Mobile OTP', 'subtitle' => 'Transactional notifications & OTP delivery adapters'],
    'auth_crypto' => ['title' => 'Auth & AES-256-GCM Crypto', 'subtitle' => 'Dedicated 32-byte encryption key & Google OAuth PKCE'],
    'operations'  => ['title' => 'Operational Queues', 'subtitle' => 'Failed transactional outbox & order reconciliation queue'],
    'runtime'     => ['title' => 'Runtime, Hardening & TLS', 'subtitle' => 'Required PHP extensions, debug flags, OS cron & HTTPS'],
];

$summary = is_array($scorecard['summary'] ?? null) ? $scorecard['summary'] : [];
$overallStatus = (string) ($scorecard['status'] ?? 'degraded');
$environment = (string) ($scorecard['environment'] ?? 'local');
$totalChecks = (int) ($summary['total'] ?? count($scorecard['checks'] ?? []));
$passedChecks = (int) ($summary['passed'] ?? 0);
$failedCritical = (int) ($summary['failed_critical'] ?? 0);
$failedWarning = (int) ($summary['failed_warning'] ?? 0);
$scorePct = (float) ($summary['score_percent'] ?? 0.0);
$schemaCurrent = (string) ($scorecard['schema_current'] ?? 'unknown');
$schemaTarget = (string) ($scorecard['schema_target'] ?? 'unknown');
$checkedAt = (string) ($scorecard['checked_at'] ?? gmdate('c'));

$statusTone = 'red';
$statusLabel = 'DEGRADED';
if ($overallStatus === ProductionPreflightService::STATUS_READY) {
    $statusTone = 'green';
    $statusLabel = 'PRODUCTION READY';
} elseif ($overallStatus === ProductionPreflightService::STATUS_LOCAL_DEV_INCOMPLETE) {
    $statusTone = 'amber';
    $statusLabel = 'LOCAL DEV INCOMPLETE';
}

$checksByGroup = [];
foreach (array_keys($groupCatalog) as $gKey) {
    $checksByGroup[$gKey] = [];
}
foreach (($scorecard['checks'] ?? []) as $chk) {
    $gk = (string) ($chk['group'] ?? 'runtime');
    if (!isset($checksByGroup[$gk])) {
        $checksByGroup[$gk] = [];
    }
    $checksByGroup[$gk][] = $chk;
}

$cliStrictSnippet = "# Run strict production readiness gate (exits non-zero if any check fails)\n"
    . "wp cnm preflight --strict\n\n"
    . "# Machine-readable JSON output for CI/CD release pipelines\n"
    . "wp cnm preflight --strict --format=json\n";

$crontabSnippet = "# CNM Student Dashboard — Production OS Crontab (requires DISABLE_WP_CRON=true)\n"
    . "# 1. Drain transactional outbox every minute (admissions, emails, WhatsApp)\n"
    . "* * * * * cd /var/www/cnm/public && /usr/local/bin/wp cnm outbox run --batch-size=25 --quiet >> /var/log/cnm-outbox.log 2>&1\n\n"
    . "# 2. Execute due WordPress scheduled events every 5 minutes\n"
    . "*/5 * * * * cd /var/www/cnm/public && /usr/local/bin/wp cron event run --due-now --quiet >> /var/log/cnm-wpcron.log 2>&1\n\n"
    . "# 3. Audit pending commerce reconciliations every 15 minutes (dry-run telemetry)\n"
    . "*/15 * * * * cd /var/www/cnm/public && /usr/local/bin/wp cnm commerce reconcile --dry-run >> /var/log/cnm-reconcile.log 2>&1\n";

$initialPayloadJson = wp_json_encode(
    [
        'scorecard' => $scorecard,
        'restUrl'   => $restUrl,
        'nonce'     => $nonce,
    ],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '{}';
?>

<style>
.cnm-pf-page {
    max-width: 1360px;
    margin: 0 auto;
    padding: 24px 24px 48px;
    color: var(--cnm-os-text, #F4F7FC);
    box-sizing: border-box;
}
.cnm-pf-page *, .cnm-pf-page *::before, .cnm-pf-page *::after {
    box-sizing: border-box;
}

/* Status semantic colors (WCAG AA >= 4.5:1 on both Dark & Alabaster Light) */
:root,
html[data-cnm-admin-theme="dark"] {
    --cnm-pf-green-bg: rgba(16, 185, 129, 0.14);
    --cnm-pf-green-border: rgba(52, 211, 153, 0.42);
    --cnm-pf-green-fg: #6EE7B7;
    --cnm-pf-amber-bg: rgba(245, 158, 11, 0.15);
    --cnm-pf-amber-border: rgba(251, 191, 36, 0.45);
    --cnm-pf-amber-fg: #FCD34D;
    --cnm-pf-red-bg: rgba(239, 68, 68, 0.16);
    --cnm-pf-red-border: rgba(248, 113, 113, 0.45);
    --cnm-pf-red-fg: #FCA5A5;
    --cnm-pf-code-bg: #050912;
    --cnm-pf-code-fg: #E2E8F0;
}
html[data-cnm-admin-theme="light"],
html[data-cnm-theme="light"] {
    --cnm-pf-green-bg: #DCFCE7;
    --cnm-pf-green-border: #86EFAC;
    --cnm-pf-green-fg: #14532D;
    --cnm-pf-amber-bg: #FEF3C7;
    --cnm-pf-amber-border: #FCD34D;
    --cnm-pf-amber-fg: #78350F;
    --cnm-pf-red-bg: #FEE2E2;
    --cnm-pf-red-border: #FCA5A5;
    --cnm-pf-red-fg: #7F1D1D;
    --cnm-pf-code-bg: #0F172A;
    --cnm-pf-code-fg: #F1F5F9;
}

.cnm-pf-hero {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    padding: 22px 24px;
    border-radius: 14px;
    background: var(--cnm-os-surface, #0C1424);
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
    box-shadow: var(--cnm-os-shadow, 0 10px 30px rgba(0, 0, 0, 0.36));
    margin-bottom: 20px;
}
.cnm-pf-hero-copy {
    flex: 1 1 420px;
    min-width: 0;
}
.cnm-pf-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--cnm-os-accent, #F2B84B);
    margin-bottom: 6px;
}
.cnm-pf-title {
    margin: 0 0 6px;
    font-size: 24px;
    font-weight: 800;
    line-height: 1.25;
    color: var(--cnm-os-text, #F4F7FC);
}
.cnm-pf-subtitle {
    margin: 0;
    font-size: 13.5px;
    line-height: 1.5;
    color: var(--cnm-os-text-secondary, #CBD5E1);
}
.cnm-pf-hero-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.cnm-pf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 44px;
    padding: 0 16px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid var(--cnm-os-border-strong, rgba(148, 163, 184, 0.25));
    background: var(--cnm-os-surface-elevated, #111C31);
    color: var(--cnm-os-text, #F4F7FC);
    text-decoration: none;
    transition: transform 0.12s ease, opacity 0.15s ease, border-color 0.15s ease;
}
.cnm-pf-btn:hover {
    border-color: var(--cnm-os-accent, #F2B84B);
}
.cnm-pf-btn:focus-visible {
    outline: 2px solid var(--cnm-os-accent, #F2B84B);
    outline-offset: 2px;
}
.cnm-pf-btn--primary {
    background: var(--cnm-os-primary-btn-bg, #F2B84B);
    color: var(--cnm-os-primary-btn-fg, #09111F);
    border-color: transparent;
}
.cnm-pf-btn:disabled {
    opacity: 0.6;
    cursor: wait;
}

.cnm-pf-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    border: 1px solid transparent;
    white-space: nowrap;
}
.cnm-pf-pill--green {
    background: var(--cnm-pf-green-bg);
    border-color: var(--cnm-pf-green-border);
    color: var(--cnm-pf-green-fg);
}
.cnm-pf-pill--amber {
    background: var(--cnm-pf-amber-bg);
    border-color: var(--cnm-pf-amber-border);
    color: var(--cnm-pf-amber-fg);
}
.cnm-pf-pill--red {
    background: var(--cnm-pf-red-bg);
    border-color: var(--cnm-pf-red-border);
    color: var(--cnm-pf-red-fg);
}

.cnm-pf-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}
.cnm-pf-kpi-card {
    padding: 16px 18px;
    border-radius: 12px;
    background: var(--cnm-os-surface, #0C1424);
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
}
.cnm-pf-kpi-label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--cnm-os-text-muted, #94A3B8);
    margin-bottom: 6px;
}
.cnm-pf-kpi-value {
    font-size: 24px;
    font-weight: 800;
    line-height: 1.2;
    color: var(--cnm-os-text, #F4F7FC);
}
.cnm-pf-kpi-sub {
    margin-top: 4px;
    font-size: 12px;
    color: var(--cnm-os-text-secondary, #CBD5E1);
}

.cnm-pf-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}
.cnm-pf-filter-group {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 8px;
}
.cnm-pf-filter-btn {
    min-height: 44px;
    padding: 0 14px;
    border-radius: 9px;
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
    background: var(--cnm-os-surface, #0C1424);
    color: var(--cnm-os-text-secondary, #CBD5E1);
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
}
.cnm-pf-filter-btn[aria-pressed="true"] {
    background: var(--cnm-os-accent-soft, rgba(242, 184, 75, 0.12));
    border-color: var(--cnm-os-accent-border, rgba(242, 184, 75, 0.36));
    color: var(--cnm-os-text, #F4F7FC);
}
.cnm-pf-live-meta {
    font-size: 12.5px;
    color: var(--cnm-os-text-muted, #94A3B8);
}
html[data-cnm-admin-theme="light"] .cnm-pf-live-meta {
    color: #334155;
}

.cnm-pf-groups-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
    gap: 18px;
    margin-bottom: 24px;
}
.cnm-pf-group-card {
    display: flex;
    flex-direction: column;
    border-radius: 14px;
    background: var(--cnm-os-surface, #0C1424);
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
    overflow: hidden;
}
.cnm-pf-group-card--green { border-top: 3px solid var(--cnm-pf-green-fg); }
.cnm-pf-group-card--amber { border-top: 3px solid var(--cnm-pf-amber-fg); }
.cnm-pf-group-card--red   { border-top: 3px solid var(--cnm-pf-red-fg); }

.cnm-pf-group-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 16px 18px 12px;
    border-bottom: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
}
.cnm-pf-group-title {
    margin: 0;
    font-size: 15.5px;
    font-weight: 800;
    color: var(--cnm-os-text, #F4F7FC);
}
.cnm-pf-group-sub {
    margin: 3px 0 0;
    font-size: 12px;
    color: var(--cnm-os-text-muted, #94A3B8);
}

.cnm-pf-check-list {
    list-style: none;
    margin: 0;
    padding: 0;
}
.cnm-pf-check-row {
    padding: 12px 18px;
    border-bottom: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
}
.cnm-pf-check-row:last-child {
    border-bottom: none;
}
.cnm-pf-check-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 4px;
}
.cnm-pf-check-name {
    font-size: 13px;
    font-weight: 700;
    color: var(--cnm-os-text, #F4F7FC);
    word-break: break-word;
}
.cnm-pf-check-badges {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cnm-pf-check-detail {
    font-size: 12.5px;
    line-height: 1.45;
    color: var(--cnm-os-text-secondary, #CBD5E1);
    margin: 0;
}
.cnm-pf-check-action {
    margin: 6px 0 0;
    padding: 7px 10px;
    border-radius: 7px;
    background: var(--cnm-os-surface-subtle, #09101E);
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
    font-size: 12px;
    line-height: 1.45;
    color: var(--cnm-os-text-secondary, #CBD5E1);
}
.cnm-pf-check-action strong {
    color: var(--cnm-os-text, #F4F7FC);
}

.cnm-pf-ops-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
    gap: 18px;
}
.cnm-pf-snippet-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 18px 20px;
    border-radius: 14px;
    background: var(--cnm-os-surface, #0C1424);
    border: 1px solid var(--cnm-os-border, rgba(148, 163, 184, 0.14));
}
.cnm-pf-snippet-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.cnm-pf-snippet-title {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
    color: var(--cnm-os-text, #F4F7FC);
}
.cnm-pf-snippet-desc {
    margin: 0;
    font-size: 12.5px;
    line-height: 1.45;
    color: var(--cnm-os-text-secondary, #CBD5E1);
}
.cnm-pf-pre {
    margin: 0;
    padding: 14px 16px;
    border-radius: 10px;
    background: var(--cnm-pf-code-bg);
    color: var(--cnm-pf-code-fg);
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 12px;
    line-height: 1.55;
    overflow-x: auto;
    max-height: 360px;
    white-space: pre;
    border: 1px solid rgba(148, 163, 184, 0.22);
}

@media (max-width: 720px) {
    .cnm-pf-page { padding: 16px 14px 36px; }
    .cnm-pf-groups-grid, .cnm-pf-ops-grid { grid-template-columns: 1fr; }
}
</style>

<main class="cnm-pf-page" id="cnmPreflightConsole" aria-labelledby="cnmPreflightHeading">
    <section class="cnm-pf-hero">
        <div class="cnm-pf-hero-copy">
            <div class="cnm-pf-eyebrow">PRODUCTION LAUNCH GATE · ZERO-SECRET AUDIT</div>
            <h1 class="cnm-pf-title" id="cnmPreflightHeading">28-Check Production Launch Preflight Console</h1>
            <p class="cnm-pf-subtitle">
                Live operational readiness across database parity, Razorpay commerce, Indian 18% GST, Cloud HLS media, WhatsApp/OTP, AES-256-GCM cryptography, queues, and TLS hardening. Raw secret values are never read into HTML or stored in the database.
            </p>
        </div>
        <div class="cnm-pf-hero-actions">
            <span id="cnmPreflightStatusPill" class="cnm-pf-pill cnm-pf-pill--<?php echo esc_attr($statusTone); ?>" role="status" aria-live="polite">
                <?php echo esc_html($statusLabel); ?>
            </span>
            <button type="button" id="cnmPreflightRefreshBtn" class="cnm-pf-btn cnm-pf-btn--primary">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                <span>Live Refresh</span>
            </button>
        </div>
    </section>

    <!-- Summary KPI Grid -->
    <section class="cnm-pf-kpi-grid" aria-label="Preflight Summary Metrics">
        <div class="cnm-pf-kpi-card">
            <div class="cnm-pf-kpi-label">Readiness Score</div>
            <div class="cnm-pf-kpi-value" id="cnmPfKpiScore"><?php echo esc_html(number_format($scorePct, 1)); ?>%</div>
            <div class="cnm-pf-kpi-sub" id="cnmPfKpiPassed"><?php echo (int) $passedChecks; ?> / <?php echo (int) $totalChecks; ?> checks passed</div>
        </div>
        <div class="cnm-pf-kpi-card">
            <div class="cnm-pf-kpi-label">Critical Blockers</div>
            <div class="cnm-pf-kpi-value" id="cnmPfKpiCritical"><?php echo (int) $failedCritical; ?></div>
            <div class="cnm-pf-kpi-sub">Must be 0 before production go-live</div>
        </div>
        <div class="cnm-pf-kpi-card">
            <div class="cnm-pf-kpi-label">Warnings / Staged</div>
            <div class="cnm-pf-kpi-value" id="cnmPfKpiWarning"><?php echo (int) $failedWarning; ?></div>
            <div class="cnm-pf-kpi-sub">Messaging, OAuth, cron &amp; queue checks</div>
        </div>
        <div class="cnm-pf-kpi-card">
            <div class="cnm-pf-kpi-label">Environment &amp; Schema</div>
            <div class="cnm-pf-kpi-value" id="cnmPfKpiEnv"><?php echo esc_html(strtoupper($environment)); ?></div>
            <div class="cnm-pf-kpi-sub" id="cnmPfKpiSchema">Schema <?php echo esc_html($schemaCurrent); ?> / <?php echo esc_html($schemaTarget); ?></div>
        </div>
        <div class="cnm-pf-kpi-card">
            <div class="cnm-pf-kpi-label">Frontend Asset Pipeline</div>
            <?php if (is_array($assetStats) && isset($assetStats['savings_pct'])): ?>
                <div class="cnm-pf-kpi-value">-<?php echo esc_html(number_format((float) $assetStats['savings_pct'], 1)); ?>%</div>
                <div class="cnm-pf-kpi-sub">
                    <?php echo esc_html((string) ($assetStats['files_count'] ?? 0)); ?> bundles &middot;
                    <?php echo esc_html(number_format(((int) ($assetStats['dist_bytes'] ?? 0)) / 1024, 0)); ?> KB dist
                </div>
            <?php else: ?>
                <div class="cnm-pf-kpi-value">Fallback</div>
                <div class="cnm-pf-kpi-sub">Run <code>npm run build</code> for esbuild dist</div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Automated Ops Alerts & Sentry Error Hook Telemetry -->
    <?php
    $pfAlertsList = is_array($opsAlerts['alerts'] ?? null) ? $opsAlerts['alerts'] : [];
    $pfAlertTone  = ($opsAlerts['status'] ?? 'healthy') === 'critical' ? 'crit' : (($opsAlerts['status'] ?? 'healthy') === 'warning' ? 'warn' : 'ok');
    ?>
    <section class="cnm-gov-card" id="cnmPreflightOpsAlerts" aria-label="Automated Ops Alerts and Error Monitor">
        <div class="cnm-gov-card-head">
            <div>
                <h2 class="cnm-gov-card-title">Automated Ops Alerts &amp; Error Diagnostics</h2>
                <p class="cnm-gov-card-sub">
                    Sentry Hook: <?php echo !empty($errorMonitor['sentry_configured']) ? 'Active (' . esc_html((string) ($errorMonitor['sentry_host'] ?? '')) . ')' : 'Local Fallback (set CNM_SENTRY_DSN)'; ?>
                    &middot; Errors (24h): <?php echo (int) ($errorMonitor['error_count_24h'] ?? 0); ?>
                </p>
            </div>
            <div class="cnm-gov-actions">
                <span class="cnm-gov-pill cnm-gov-pill--<?php echo esc_attr($pfAlertTone); ?>">
                    <?php echo esc_html(strtoupper((string) ($opsAlerts['status'] ?? 'healthy'))); ?>
                </span>
                <a href="<?php echo esc_url(home_url('/admin/queues')); ?>" class="cnm-gov-btn cnm-gov-btn--sm">Open Queues &amp; Alerts</a>
                <a href="<?php echo esc_url(home_url('/admin/audit')); ?>" class="cnm-gov-btn cnm-gov-btn--sm">Open Audit Trail</a>
            </div>
        </div>
        <?php if (empty($pfAlertsList)): ?>
            <div class="cnm-gov-empty">All automated operational thresholds (outbox dead-letter, payment failures, cron freshness, error rate) are nominal.</div>
        <?php else: ?>
            <div class="cnm-gov-alerts-list">
                <?php foreach ($pfAlertsList as $pfAlert): ?>
                    <article class="cnm-gov-alert-item <?php echo ($pfAlert['severity'] ?? '') === 'critical' ? 'is-critical' : ''; ?>">
                        <div class="cnm-gov-alert-item-head">
                            <h3 class="cnm-gov-alert-title"><?php echo esc_html((string) ($pfAlert['title'] ?? '')); ?></h3>
                            <span class="cnm-gov-pill cnm-gov-pill--<?php echo ($pfAlert['severity'] ?? '') === 'critical' ? 'crit' : 'warn'; ?>">
                                <?php echo esc_html(strtoupper((string) ($pfAlert['severity'] ?? 'warning'))); ?>
                            </span>
                        </div>
                        <p class="cnm-gov-alert-detail"><?php echo esc_html((string) ($pfAlert['detail'] ?? '')); ?></p>
                        <div>
                            <a href="<?php echo esc_url((string) ($pfAlert['action_url'] ?? home_url('/admin/queues'))); ?>" class="cnm-gov-btn cnm-gov-btn--sm">
                                <?php echo esc_html((string) ($pfAlert['action_label'] ?? 'Inspect')); ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Filter & Live Status Toolbar -->
    <div class="cnm-pf-toolbar">
        <div class="cnm-pf-filter-group" role="group" aria-label="Filter preflight checks">
            <button type="button" class="cnm-pf-filter-btn" data-pf-filter="all" aria-pressed="true">All Checks (<span id="cnmPfCountAll"><?php echo (int) $totalChecks; ?></span>)</button>
            <button type="button" class="cnm-pf-filter-btn" data-pf-filter="failed" aria-pressed="false">Failing Only (<span id="cnmPfCountFailed"><?php echo (int) ($totalChecks - $passedChecks); ?></span>)</button>
            <button type="button" class="cnm-pf-filter-btn" data-pf-filter="critical" aria-pressed="false">Critical Failures (<span id="cnmPfCountCrit"><?php echo (int) $failedCritical; ?></span>)</button>
            <button type="button" class="cnm-pf-filter-btn" data-pf-filter="passed" aria-pressed="false">Passing (<span id="cnmPfCountPass"><?php echo (int) $passedChecks; ?></span>)</button>
        </div>
        <div class="cnm-pf-live-meta" id="cnmPfLastChecked" aria-live="polite">
            Last checked: <?php echo esc_html($checkedAt); ?>
        </div>
    </div>

    <!-- 8 Grouped Readiness Cards -->
    <section class="cnm-pf-groups-grid" id="cnmPfGroupsGrid" aria-label="Readiness Check Groups">
        <?php foreach ($groupCatalog as $gKey => $gMeta): ?>
            <?php
            $items = $checksByGroup[$gKey] ?? [];
            $gTotal = count($items);
            $gPassed = 0;
            $gCritFail = 0;
            foreach ($items as $it) {
                if (!empty($it['passed'])) {
                    $gPassed++;
                } elseif (($it['severity'] ?? '') === 'critical') {
                    $gCritFail++;
                }
            }
            $gTone = ($gTotal > 0 && $gPassed === $gTotal) ? 'green' : ($gCritFail > 0 ? 'red' : 'amber');
            ?>
            <article class="cnm-pf-group-card cnm-pf-group-card--<?php echo esc_attr($gTone); ?>" data-pf-group="<?php echo esc_attr($gKey); ?>">
                <div class="cnm-pf-group-head">
                    <div>
                        <h2 class="cnm-pf-group-title"><?php echo esc_html($gMeta['title']); ?></h2>
                        <p class="cnm-pf-group-sub"><?php echo esc_html($gMeta['subtitle']); ?></p>
                    </div>
                    <span class="cnm-pf-pill cnm-pf-pill--<?php echo esc_attr($gTone); ?>">
                        <?php echo (int) $gPassed; ?>/<?php echo (int) $gTotal; ?> PASS
                    </span>
                </div>
                <ul class="cnm-pf-check-list">
                    <?php foreach ($items as $chk): ?>
                        <?php
                        $cPassed = !empty($chk['passed']);
                        $cSev = (string) ($chk['severity'] ?? 'warning');
                        $cStatus = (string) ($chk['status'] ?? ($cPassed ? 'ok' : 'fail'));
                        $cTone = $cPassed ? 'green' : ($cSev === 'critical' ? 'red' : 'amber');
                        ?>
                        <li class="cnm-pf-check-row"
                            data-pf-passed="<?php echo $cPassed ? '1' : '0'; ?>"
                            data-pf-severity="<?php echo esc_attr($cSev); ?>">
                            <div class="cnm-pf-check-top">
                                <span class="cnm-pf-check-name"><?php echo esc_html((string) ($chk['label'] ?? $chk['id'] ?? '')); ?></span>
                                <span class="cnm-pf-check-badges">
                                    <span class="cnm-pf-pill cnm-pf-pill--<?php echo esc_attr($cTone); ?>">
                                        <?php echo esc_html(strtoupper($cStatus)); ?>
                                    </span>
                                </span>
                            </div>
                            <p class="cnm-pf-check-detail"><?php echo esc_html((string) ($chk['detail'] ?? '')); ?></p>
                            <?php if (!$cPassed && !empty($chk['action'])): ?>
                                <p class="cnm-pf-check-action">
                                    <strong>Remediation:</strong> <?php echo esc_html((string) $chk['action']); ?>
                                </p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </section>

    <!-- Actionable Launch Snippets (Placeholders Only, Zero DB Secrets) -->
    <section class="cnm-pf-ops-grid" aria-label="Production Configuration and Operations Snippets">
        <article class="cnm-pf-snippet-card">
            <div class="cnm-pf-snippet-head">
                <h2 class="cnm-pf-snippet-title">Missing <code>wp-config.php</code> Constants</h2>
                <button type="button" id="cnmCopyWpConfigBtn" class="cnm-pf-btn cnm-pf-btn--primary">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                    <span>Copy Missing <code>wp-config.php</code> Constants Snippet</span>
                </button>
            </div>
            <p class="cnm-pf-snippet-desc">
                Dynamically lists <strong>only</strong> constants currently missing or unconfigured using safe placeholder syntax. Never stores or outputs real secrets.
            </p>
            <pre class="cnm-pf-pre" id="cnmMissingWpConfigPre" tabindex="0"><?php echo esc_html($missingConfigSnippet); ?></pre>
        </article>

        <article class="cnm-pf-snippet-card">
            <div class="cnm-pf-snippet-head">
                <h2 class="cnm-pf-snippet-title">WP-CLI Strict Preflight &amp; Linux Crontab</h2>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" id="cnmCopyCliStrictBtn" class="cnm-pf-btn">
                        <span>Copy <code>wp cnm preflight --strict</code></span>
                    </button>
                    <button type="button" id="cnmCopyCrontabBtn" class="cnm-pf-btn">
                        <span>Copy Crontab</span>
                    </button>
                </div>
            </div>
            <p class="cnm-pf-snippet-desc">
                Use <code>wp cnm preflight --strict</code> in deployment pipelines to fail closed when any required check is unready, and run the transactional outbox worker via OS cron.
            </p>
            <pre class="cnm-pf-pre" id="cnmCliStrictPre" tabindex="0"><?php echo esc_html($cliStrictSnippet); ?></pre>
            <pre class="cnm-pf-pre" id="cnmCrontabPre" tabindex="0"><?php echo esc_html($crontabSnippet); ?></pre>
        </article>
    </section>
</main>

<script>
(function () {
    'use strict';

    var boot = <?php echo $initialPayloadJson; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex-escaped JSON ?>;
    var restUrl = boot.restUrl || '/wp-json/cnm-dashboard/v1/ops/preflight';
    var restNonce = boot.nonce || (window.wpApiSettings && window.wpApiSettings.nonce) || '';
    var currentScorecard = boot.scorecard || null;
    var activeFilter = 'all';

    var GROUP_META = {
        database:    { title: 'Database & Schema Parity', subtitle: 'MySQL connectivity & TableInstaller schema sync' },
        commerce:    { title: 'Commerce & Razorpay', subtitle: 'Live/test gateway mode, API credentials & webhook HMAC' },
        legal_gst:   { title: 'Indian 18% GST & Legal', subtitle: 'Supplier state, 15-char GSTIN & registered entity name' },
        media:       { title: 'Media CDN & Signed HLS', subtitle: 'Cloudflare Stream / Bunny Stream / S3 HLS signing' },
        messaging:   { title: 'WhatsApp & Mobile OTP', subtitle: 'Transactional notifications & OTP delivery adapters' },
        auth_crypto: { title: 'Auth & AES-256-GCM Crypto', subtitle: 'Dedicated 32-byte encryption key & Google OAuth PKCE' },
        operations:  { title: 'Operational Queues', subtitle: 'Failed transactional outbox & order reconciliation queue' },
        runtime:     { title: 'Runtime, Hardening & TLS', subtitle: 'Required PHP extensions, debug flags, OS cron & HTTPS' }
    };

    var CONFIG_SNIPPETS = {
        commerce_gateway_mode: "// Commerce gateway mode (\"live\" in production, \"test\" in staging)\ndefine('CNM_COMMERCE_GATEWAY_MODE', 'live');",
        commerce_key_id: "// Razorpay live Key ID\ndefine('CNM_COMMERCE_KEY_ID', 'rzp_live_REPLACE_WITH_KEY_ID');",
        commerce_key_secret: "// Razorpay live Key Secret\ndefine('CNM_COMMERCE_KEY_SECRET', 'REPLACE_WITH_RAZORPAY_KEY_SECRET');",
        commerce_webhook_secret: "// Razorpay Webhook HMAC Secret\ndefine('CNM_COMMERCE_WEBHOOK_SECRET', 'REPLACE_WITH_RAZORPAY_WEBHOOK_SECRET');",
        gst_supplier_state: "// Registered Indian GST supplier state (CGST/SGST vs IGST)\ndefine('CNM_SUPPLIER_STATE', 'Maharashtra');",
        gst_supplier_gstin: "// 15-character registered Indian GSTIN\ndefine('CNM_SUPPLIER_GSTIN', 'REPLACE_WITH_15_CHAR_GSTIN');",
        gst_supplier_legal_name: "// Registered legal entity name for GST tax invoices\ndefine('CNM_SUPPLIER_LEGAL_NAME', 'REPLACE_WITH_REGISTERED_LEGAL_NAME');",
        media_provider: "// Cloud HLS streaming provider (\"cloudflare_stream\", \"bunny_stream\", or \"s3_hls\")\ndefine('CNM_MEDIA_PROVIDER', 'cloudflare_stream');",
        media_provider_credentials: "// Cloud HLS signing credentials (Cloudflare Stream example)\ndefine('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', 'customer-REPLACE_ME.cloudflarestream.com');\ndefine('CNM_CLOUDFLARE_SIGNING_KEY_ID', 'REPLACE_WITH_CF_SIGNING_KEY_ID');\ndefine('CNM_CLOUDFLARE_SIGNING_KEY', 'REPLACE_WITH_CF_SIGNING_PRIVATE_KEY');",
        whatsapp_provider: "// WhatsApp provider (\"meta_cloud\", \"interakt\", or \"wati\")\ndefine('CNM_WHATSAPP_PROVIDER', 'meta_cloud');",
        whatsapp_api_key: "// WhatsApp Business API token\ndefine('CNM_WHATSAPP_API_KEY', 'REPLACE_WITH_WHATSAPP_API_KEY');",
        whatsapp_phone_id: "// WhatsApp sender Phone Number ID\ndefine('CNM_WHATSAPP_PHONE_ID', 'REPLACE_WITH_WHATSAPP_PHONE_ID');",
        otp_provider: "// Mobile OTP SMS provider (\"msg91\", \"twilio\", or \"whatsapp\")\ndefine('CNM_OTP_PROVIDER', 'msg91');",
        otp_api_key: "// Mobile OTP API key\ndefine('CNM_OTP_API_KEY', 'REPLACE_WITH_OTP_API_KEY');",
        crypto_encryption_key: "// Dedicated 32+ byte AES-256-GCM key (`openssl rand -base64 32`)\ndefine('CNM_ENCRYPTION_KEY', 'REPLACE_WITH_32_BYTE_RANDOM_KEY');",
        oauth_google_client_id: "// Google OAuth 2.0 Client ID\ndefine('CNM_GOOGLE_OAUTH_CLIENT_ID', 'REPLACE_WITH_GOOGLE_CLIENT_ID.apps.googleusercontent.com');",
        oauth_google_client_secret: "// Google OAuth 2.0 Client Secret\ndefine('CNM_GOOGLE_OAUTH_CLIENT_SECRET', 'REPLACE_WITH_GOOGLE_CLIENT_SECRET');",
        wp_debug_display: "// Disable frontend PHP warning disclosure\ndefine('WP_DEBUG_DISPLAY', false);",
        wp_disable_cron: "// Offload WP-Cron to Linux OS crontab / systemd\ndefine('DISABLE_WP_CRON', true);"
    };

    function notify(msg, tone) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, { tone: tone || 'info' });
        }
    }

    function buildMissingSnippet(scorecard) {
        var checks = (scorecard && Array.isArray(scorecard.checks)) ? scorecard.checks : [];
        var blocks = [];
        for (var i = 0; i < checks.length; i++) {
            var c = checks[i];
            if (c && !c.passed && CONFIG_SNIPPETS[c.id]) {
                blocks.push(CONFIG_SNIPPETS[c.id]);
            }
        }
        if (blocks.length === 0) {
            return "// All wp-config.php production constants are configured and passing.\n";
        }
        return "/* CNM Student Dashboard — Missing wp-config.php Constants (Placeholders Only) */\n"
            + "/* Paste above: That's all, stop editing! Happy publishing. */\n\n"
            + blocks.join("\n\n") + "\n";
    }

    function applyFilter() {
        var rows = document.querySelectorAll('#cnmPfGroupsGrid .cnm-pf-check-row');
        for (var i = 0; i < rows.length; i++) {
            var r = rows[i];
            var passed = r.getAttribute('data-pf-passed') === '1';
            var sev = r.getAttribute('data-pf-severity') || '';
            var show = true;
            if (activeFilter === 'failed') {
                show = !passed;
            } else if (activeFilter === 'critical') {
                show = !passed && sev === 'critical';
            } else if (activeFilter === 'passed') {
                show = passed;
            }
            r.style.display = show ? '' : 'none';
        }
    }

    function renderScorecard(data) {
        currentScorecard = data;
        var summary = data.summary || {};
        var total = Number(summary.total || 0);
        var passed = Number(summary.passed || 0);
        var failedCrit = Number(summary.failed_critical || 0);
        var failedWarn = Number(summary.failed_warning || 0);
        var scorePct = Number(summary.score_percent || 0).toFixed(1);

        var pill = document.getElementById('cnmPreflightStatusPill');
        if (pill) {
            var st = String(data.status || 'degraded');
            var tone = st === 'ready' ? 'green' : (st === 'local_dev_incomplete' ? 'amber' : 'red');
            var label = st === 'ready' ? 'PRODUCTION READY' : (st === 'local_dev_incomplete' ? 'LOCAL DEV INCOMPLETE' : 'DEGRADED');
            pill.className = 'cnm-pf-pill cnm-pf-pill--' + tone;
            pill.textContent = label;
        }

        var setText = function (id, val) {
            var el = document.getElementById(id);
            if (el) el.textContent = String(val);
        };
        setText('cnmPfKpiScore', scorePct + '%');
        setText('cnmPfKpiPassed', passed + ' / ' + total + ' checks passed');
        setText('cnmPfKpiCritical', failedCrit);
        setText('cnmPfKpiWarning', failedWarn);
        setText('cnmPfKpiEnv', String(data.environment || 'local').toUpperCase());
        setText('cnmPfKpiSchema', 'Schema ' + (data.schema_current || 'unknown') + ' / ' + (data.schema_target || 'unknown'));
        setText('cnmPfCountAll', total);
        setText('cnmPfCountFailed', total - passed);
        setText('cnmPfCountCrit', failedCrit);
        setText('cnmPfCountPass', passed);
        setText('cnmPfLastChecked', 'Last checked: ' + (data.checked_at || new Date().toISOString()));

        var snippetEl = document.getElementById('cnmMissingWpConfigPre');
        if (snippetEl) {
            snippetEl.textContent = buildMissingSnippet(data);
        }

        var grid = document.getElementById('cnmPfGroupsGrid');
        if (!grid) return;
        while (grid.firstChild) {
            grid.removeChild(grid.firstChild);
        }

        var byGroup = {};
        var order = Object.keys(GROUP_META);
        for (var oi = 0; oi < order.length; oi++) {
            byGroup[order[oi]] = [];
        }
        var checks = Array.isArray(data.checks) ? data.checks : [];
        for (var ci = 0; ci < checks.length; ci++) {
            var chk = checks[ci];
            var gk = chk.group || 'runtime';
            if (!byGroup[gk]) {
                byGroup[gk] = [];
                order.push(gk);
            }
            byGroup[gk].push(chk);
        }

        for (var gi = 0; gi < order.length; gi++) {
            var gKey = order[gi];
            var gItems = byGroup[gKey] || [];
            var gPassed = 0;
            var gCritFail = 0;
            for (var k = 0; k < gItems.length; k++) {
                if (gItems[k].passed) gPassed++;
                else if (gItems[k].severity === 'critical') gCritFail++;
            }
            var gTone = (gItems.length > 0 && gPassed === gItems.length) ? 'green' : (gCritFail > 0 ? 'red' : 'amber');
            var meta = GROUP_META[gKey] || { title: gKey, subtitle: '' };

            var card = document.createElement('article');
            card.className = 'cnm-pf-group-card cnm-pf-group-card--' + gTone;
            card.setAttribute('data-pf-group', gKey);

            var head = document.createElement('div');
            head.className = 'cnm-pf-group-head';
            var headLeft = document.createElement('div');
            var h2 = document.createElement('h2');
            h2.className = 'cnm-pf-group-title';
            h2.textContent = meta.title;
            var sub = document.createElement('p');
            sub.className = 'cnm-pf-group-sub';
            sub.textContent = meta.subtitle;
            headLeft.appendChild(h2);
            headLeft.appendChild(sub);

            var gPill = document.createElement('span');
            gPill.className = 'cnm-pf-pill cnm-pf-pill--' + gTone;
            gPill.textContent = gPassed + '/' + gItems.length + ' PASS';

            head.appendChild(headLeft);
            head.appendChild(gPill);
            card.appendChild(head);

            var ul = document.createElement('ul');
            ul.className = 'cnm-pf-check-list';

            for (var ji = 0; ji < gItems.length; ji++) {
                var item = gItems[ji];
                var cPassed = Boolean(item.passed);
                var cSev = String(item.severity || 'warning');
                var cStatus = String(item.status || (cPassed ? 'ok' : 'fail')).toUpperCase();
                var cTone = cPassed ? 'green' : (cSev === 'critical' ? 'red' : 'amber');

                var li = document.createElement('li');
                li.className = 'cnm-pf-check-row';
                li.setAttribute('data-pf-passed', cPassed ? '1' : '0');
                li.setAttribute('data-pf-severity', cSev);

                var top = document.createElement('div');
                top.className = 'cnm-pf-check-top';
                var nameSpan = document.createElement('span');
                nameSpan.className = 'cnm-pf-check-name';
                nameSpan.textContent = item.label || item.id || '';
                var badges = document.createElement('span');
                badges.className = 'cnm-pf-check-badges';
                var badge = document.createElement('span');
                badge.className = 'cnm-pf-pill cnm-pf-pill--' + cTone;
                badge.textContent = cStatus;
                badges.appendChild(badge);
                top.appendChild(nameSpan);
                top.appendChild(badges);
                li.appendChild(top);

                var detailP = document.createElement('p');
                detailP.className = 'cnm-pf-check-detail';
                detailP.textContent = item.detail || '';
                li.appendChild(detailP);

                if (!cPassed && item.action) {
                    var actionP = document.createElement('p');
                    actionP.className = 'cnm-pf-check-action';
                    var strong = document.createElement('strong');
                    strong.textContent = 'Remediation: ';
                    actionP.appendChild(strong);
                    actionP.appendChild(document.createTextNode(String(item.action)));
                    li.appendChild(actionP);
                }

                ul.appendChild(li);
            }

            card.appendChild(ul);
            grid.appendChild(card);
        }

        applyFilter();
    }

    function copyTextFromElement(elId, label) {
        var el = document.getElementById(elId);
        if (!el) return;
        var text = el.textContent || '';
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function () {
                notify(label + ' copied to clipboard.', 'success');
            }).catch(function () {
                fallbackCopy(text, label);
            });
        } else {
            fallbackCopy(text, label);
        }
    }

    function fallbackCopy(text, label) {
        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', 'readonly');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            notify(label + ' copied to clipboard.', 'success');
        } catch (e) {
            notify('Unable to copy automatically — select the snippet manually.', 'warning');
        }
    }

    var filterBtns = document.querySelectorAll('.cnm-pf-filter-btn');
    for (var fi = 0; fi < filterBtns.length; fi++) {
        filterBtns[fi].addEventListener('click', function () {
            activeFilter = this.getAttribute('data-pf-filter') || 'all';
            for (var j = 0; j < filterBtns.length; j++) {
                filterBtns[j].setAttribute('aria-pressed', filterBtns[j] === this ? 'true' : 'false');
            }
            applyFilter();
        });
    }

    var refreshBtn = document.getElementById('cnmPreflightRefreshBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            refreshBtn.disabled = true;
            fetch(restUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: restNonce ? { 'X-WP-Nonce': restNonce } : {}
            })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then(function (data) {
                    if (data && Array.isArray(data.checks)) {
                        renderScorecard(data);
                        notify('Preflight scorecard refreshed (' + data.checks.length + ' checks).', 'success');
                    } else {
                        notify('Unexpected preflight response format.', 'warning');
                    }
                })
                .catch(function (err) {
                    notify('Preflight refresh failed: ' + (err && err.message ? err.message : 'network error'), 'error');
                })
                .finally(function () {
                    refreshBtn.disabled = false;
                });
        });
    }

    var copyWpBtn = document.getElementById('cnmCopyWpConfigBtn');
    if (copyWpBtn) {
        copyWpBtn.addEventListener('click', function () {
            copyTextFromElement('cnmMissingWpConfigPre', 'Missing wp-config.php constants snippet');
        });
    }
    var copyCliBtn = document.getElementById('cnmCopyCliStrictBtn');
    if (copyCliBtn) {
        copyCliBtn.addEventListener('click', function () {
            copyTextFromElement('cnmCliStrictPre', 'WP-CLI strict preflight command');
        });
    }
    var copyCronBtn = document.getElementById('cnmCopyCrontabBtn');
    if (copyCronBtn) {
        copyCronBtn.addEventListener('click', function () {
            copyTextFromElement('cnmCrontabPre', 'Linux crontab snippet');
        });
    }
})();
</script>
