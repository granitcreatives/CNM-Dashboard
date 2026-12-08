<?php
/**
 * Admin OS Console: Live 28-Check Production Launch Preflight (`/admin/preflight`)
 *
 * Decomposed into partials under `templates/admin/partials/` with externalized
 * `assets/css/admin-modules.css` and `assets/js/admin-modules.js`.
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
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/admin-governance.css', 'cnm-admin-governance');
    cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
}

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

<main class="cnm-pf-page" id="cnmPreflightConsole" aria-labelledby="cnmPreflightHeading">
    <?php
    include __DIR__ . '/partials/preflight-summary-and-alerts.php';
    include __DIR__ . '/partials/preflight-checks-and-snippets.php';
    ?>
</main>

<script id="cnm-preflight-boot" type="application/json"><?php echo $initialPayloadJson; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex-escaped JSON ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-modules.js', 'cnm-admin-modules');
}
?>
