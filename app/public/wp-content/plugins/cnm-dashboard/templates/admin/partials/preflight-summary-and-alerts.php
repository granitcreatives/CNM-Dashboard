<?php
/**
 * Partial: Production Launch Preflight Hero, KPI Summary Grid, and Automated Ops Alerts.
 *
 * @var string      $statusTone
 * @var string      $statusLabel
 * @var float       $scorePct
 * @var int         $passedChecks
 * @var int         $totalChecks
 * @var int         $failedCritical
 * @var int         $failedWarning
 * @var string      $environment
 * @var string      $schemaCurrent
 * @var string      $schemaTarget
 * @var array|null  $assetStats
 * @var array       $opsAlerts
 * @var array       $errorMonitor
 */

if (!defined('ABSPATH')) {
    exit;
}

$pfAlertsList = is_array($opsAlerts['alerts'] ?? null) ? $opsAlerts['alerts'] : [];
$pfAlertTone  = ($opsAlerts['status'] ?? 'healthy') === 'critical' ? 'crit' : (($opsAlerts['status'] ?? 'healthy') === 'warning' ? 'warn' : 'ok');
?>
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
