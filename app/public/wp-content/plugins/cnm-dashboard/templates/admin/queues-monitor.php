<?php
/**
 * Admin OS Console: Outbox, Cron Queue Health, Error Monitor & Automated Ops Alerts (`/admin/queues`)
 *
 * @var array<string, mixed> $queueSnapshot
 * @var array<string, mixed> $opsAlerts
 * @var array<string, mixed> $errorMonitor
 * @var string               $queuesRestUrl
 * @var string               $restNonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeTab = 'queues';
include __DIR__ . '/nav-header.php';

cnm_enqueue_print_style('css/admin-governance.css', 'cnm-admin-governance');

$queueSnapshot = is_array($queueSnapshot ?? null) ? $queueSnapshot : [];
$outbox        = is_array($queueSnapshot['outbox'] ?? null) ? $queueSnapshot['outbox'] : [];
$outboxSummary = is_array($outbox['summary'] ?? null) ? $outbox['summary'] : [];
$failedJobs    = is_array($outbox['failed_jobs'] ?? null) ? $outbox['failed_jobs'] : [];
$cron          = is_array($queueSnapshot['cron'] ?? null) ? $queueSnapshot['cron'] : [];
$cronJobs      = is_array($cron['jobs'] ?? null) ? $cron['jobs'] : [];
$reconcile     = is_array($queueSnapshot['reconciliation'] ?? null) ? $queueSnapshot['reconciliation'] : [];
$reconcileOrders = is_array($reconcile['orders'] ?? null) ? $reconcile['orders'] : [];

$opsAlerts     = is_array($opsAlerts ?? null) ? $opsAlerts : ['status' => 'healthy', 'alerts' => []];
$alertsList    = is_array($opsAlerts['alerts'] ?? null) ? $opsAlerts['alerts'] : [];
$errorMonitor  = is_array($errorMonitor ?? null) ? $errorMonitor : [];
$recentErrors  = is_array($errorMonitor['recent_errors'] ?? null) ? $errorMonitor['recent_errors'] : [];

$restUrl = !empty($queuesRestUrl) ? (string) $queuesRestUrl : rest_url('cnm-dashboard/v1/ops/queues');
$nonce   = !empty($restNonce) ? (string) $restNonce : wp_create_nonce('wp_rest');
?>

<main class="cnm-gov-page"
      id="cnmQueuesRoot"
      data-rest-url="<?php echo esc_attr($restUrl); ?>"
      data-rest-nonce="<?php echo esc_attr($nonce); ?>">

    <div class="cnm-gov-head">
        <div>
            <h1 class="cnm-gov-title">Queues, Cron &amp; Error Diagnostics</h1>
            <p class="cnm-gov-sub">
                Live operational monitor for transactional outbox events, WordPress cron workers, commerce reconciliation, Sentry error hooks, and automated ops alerts.
            </p>
        </div>
        <div class="cnm-gov-actions">
            <button type="button" id="cnmQueuesRefreshBtn" class="cnm-gov-btn">Refresh Snapshot</button>
            <button type="button" id="cnmQueuesReleaseLeasesBtn" class="cnm-gov-btn">Release Stale Leases</button>
            <button type="button" id="cnmQueuesReplayAllBtn" class="cnm-gov-btn">Replay Failed Batch</button>
            <button type="button" id="cnmQueuesRunWorkerBtn" class="cnm-gov-btn cnm-gov-btn--primary">Run Outbox Worker</button>
        </div>
    </div>

    <div id="cnmQueuesStatusBanner" class="cnm-gov-status-banner" role="status" aria-live="polite" hidden></div>

    <!-- Outbox & Queue KPI Strip -->
    <section class="cnm-gov-kpi-grid" aria-label="Outbox and Queue Metrics">
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Pending Outbox</div>
            <div class="cnm-gov-kpi-val"><?php echo (int) ($outboxSummary['pending'] ?? 0); ?></div>
            <div class="cnm-gov-kpi-sub"><?php echo (int) ($outboxSummary['due_now'] ?? 0); ?> due immediately</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Failed / Dead-Letter</div>
            <?php $failedCnt = (int) ($outboxSummary['failed'] ?? 0); ?>
            <div class="cnm-gov-kpi-val <?php echo $failedCnt > 0 ? 'is-danger' : 'is-ok'; ?>"><?php echo (int) $failedCnt; ?></div>
            <div class="cnm-gov-kpi-sub">Safe replay resets to pending</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Processing / Stale</div>
            <div class="cnm-gov-kpi-val <?php echo ((int) ($outboxSummary['stale_leases'] ?? 0)) > 0 ? 'is-warn' : ''; ?>">
                <?php echo (int) ($outboxSummary['processing'] ?? 0); ?>
            </div>
            <div class="cnm-gov-kpi-sub"><?php echo (int) ($outboxSummary['stale_leases'] ?? 0); ?> expired lease(s)</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Completed Outbox</div>
            <div class="cnm-gov-kpi-val is-ok"><?php echo (int) ($outboxSummary['completed'] ?? 0); ?></div>
            <div class="cnm-gov-kpi-sub">Total tracked: <?php echo (int) ($outboxSummary['total'] ?? 0); ?></div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Reconciliation Queue</div>
            <?php $recCnt = (int) ($reconcile['count'] ?? 0); ?>
            <div class="cnm-gov-kpi-val <?php echo $recCnt > 0 ? 'is-warn' : 'is-ok'; ?>"><?php echo (int) $recCnt; ?></div>
            <div class="cnm-gov-kpi-sub">Orders awaiting admission sync</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Error Monitor (24h)</div>
            <div class="cnm-gov-kpi-val"><?php echo (int) ($errorMonitor['error_count_24h'] ?? 0); ?></div>
            <div class="cnm-gov-kpi-sub">
                Sentry: <?php echo !empty($errorMonitor['sentry_configured']) ? esc_html((string) ($errorMonitor['sentry_host'] ?? 'active')) : 'Local fallback'; ?>
            </div>
        </div>
    </section>

    <!-- Automated Ops Alerts -->
    <section class="cnm-gov-card" aria-label="Automated Ops Alerts">
        <div class="cnm-gov-card-head">
            <div>
                <h2 class="cnm-gov-card-title">Automated Operational Alerts</h2>
                <p class="cnm-gov-card-sub">Monitors failed payment spikes, outbox dead-letter thresholds, stale leases, overdue cron jobs, and error rate spikes.</p>
            </div>
            <?php $alertTone = ($opsAlerts['status'] ?? 'healthy') === 'critical' ? 'crit' : (($opsAlerts['status'] ?? 'healthy') === 'warning' ? 'warn' : 'ok'); ?>
            <span class="cnm-gov-pill cnm-gov-pill--<?php echo esc_attr($alertTone); ?>">
                <?php echo esc_html(strtoupper((string) ($opsAlerts['status'] ?? 'healthy'))); ?>
            </span>
        </div>

        <?php if (empty($alertsList)): ?>
            <div class="cnm-gov-empty">All operational thresholds are nominal. Zero active alerts.</div>
        <?php else: ?>
            <div class="cnm-gov-alerts-list">
                <?php foreach ($alertsList as $alert): ?>
                    <article class="cnm-gov-alert-item <?php echo ($alert['severity'] ?? '') === 'critical' ? 'is-critical' : ''; ?>">
                        <div class="cnm-gov-alert-item-head">
                            <h3 class="cnm-gov-alert-title"><?php echo esc_html((string) ($alert['title'] ?? '')); ?></h3>
                            <span class="cnm-gov-pill cnm-gov-pill--<?php echo ($alert['severity'] ?? '') === 'critical' ? 'crit' : 'warn'; ?>">
                                <?php echo esc_html(strtoupper((string) ($alert['severity'] ?? 'warning'))); ?>
                            </span>
                        </div>
                        <p class="cnm-gov-alert-detail"><?php echo esc_html((string) ($alert['detail'] ?? '')); ?></p>
                        <div>
                            <a href="<?php echo esc_url((string) ($alert['action_url'] ?? home_url('/admin/queues'))); ?>" class="cnm-gov-btn cnm-gov-btn--sm">
                                <?php echo esc_html((string) ($alert['action_label'] ?? 'Inspect')); ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Failed Outbox Jobs -->
    <section class="cnm-gov-card" aria-label="Failed Outbox Jobs">
        <div class="cnm-gov-card-head">
            <div>
                <h2 class="cnm-gov-card-title">Failed &amp; Dead-Letter Outbox Events</h2>
                <p class="cnm-gov-card-sub">Replay individual failed jobs back to pending without duplicating already-committed side effects.</p>
            </div>
        </div>
        <div class="cnm-gov-table-wrap">
            <table class="cnm-gov-table">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Event Type</th>
                        <th scope="col">Student</th>
                        <th scope="col">Attempts</th>
                        <th scope="col">Last Error</th>
                        <th scope="col">Updated</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($failedJobs)): ?>
                        <tr>
                            <td colspan="7" class="cnm-gov-empty">No failed or dead-letter outbox events.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($failedJobs as $job): ?>
                            <tr>
                                <td class="cnm-gov-mono">#<?php echo (int) ($job['id'] ?? 0); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($job['event_type'] ?? '')); ?></td>
                                <td class="cnm-gov-mono">#<?php echo (int) ($job['student_id'] ?? 0); ?></td>
                                <td class="cnm-gov-mono"><?php echo (int) ($job['attempts'] ?? 0); ?>/<?php echo (int) ($job['max_attempts'] ?? 0); ?></td>
                                <td><?php echo esc_html((string) ($job['last_error'] ?? '—')); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($job['updated_at'] ?? '')); ?></td>
                                <td>
                                    <button type="button"
                                            class="cnm-gov-btn cnm-gov-btn--sm cnm-queue-replay-one"
                                            data-event-id="<?php echo (int) ($job['id'] ?? 0); ?>">
                                        Replay
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- WP-Cron Schedule -->
    <section class="cnm-gov-card" aria-label="WordPress Cron Schedule">
        <div class="cnm-gov-card-head">
            <div>
                <h2 class="cnm-gov-card-title">Cron Worker Schedule</h2>
                <p class="cnm-gov-card-sub">
                    Outbox Worker Scheduled: <?php echo !empty($cron['outbox_scheduled']) ? 'YES' : 'NO'; ?>
                    <?php if (!empty($cron['outbox_next_run'])): ?>
                        (Next UTC: <?php echo esc_html((string) $cron['outbox_next_run']); ?>)
                    <?php endif; ?>
                    &middot; DISABLE_WP_CRON: <?php echo !empty($cron['disable_wp_cron']) ? 'true' : 'false'; ?>
                </p>
            </div>
        </div>
        <div class="cnm-gov-table-wrap">
            <table class="cnm-gov-table">
                <thead>
                    <tr>
                        <th scope="col">Hook</th>
                        <th scope="col">Recurrence</th>
                        <th scope="col">Next Run (UTC)</th>
                        <th scope="col">State</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($cronJobs)): ?>
                        <tr>
                            <td colspan="4" class="cnm-gov-empty">No scheduled cron hooks found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($cronJobs as $cj): ?>
                            <tr>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($cj['hook'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($cj['schedule'] ?? 'single')); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($cj['next_run_utc'] ?? '')); ?></td>
                                <td>
                                    <span class="cnm-gov-pill cnm-gov-pill--<?php echo !empty($cj['overdue']) ? 'warn' : 'ok'; ?>">
                                        <?php echo !empty($cj['overdue']) ? 'OVERDUE' : 'SCHEDULED'; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Sentry & Error Diagnostics -->
    <section class="cnm-gov-card" aria-label="Error Monitoring Diagnostics">
        <div class="cnm-gov-card-head">
            <div>
                <h2 class="cnm-gov-card-title">Error Reporting &amp; Sentry Hook</h2>
                <p class="cnm-gov-card-sub">
                    Mode: <?php echo !empty($errorMonitor['sentry_configured']) ? 'Active Sentry DSN (' . esc_html((string) ($errorMonitor['sentry_host'] ?? '')) . ')' : 'Local DB Fallback (set CNM_SENTRY_DSN in wp-config.php)'; ?>
                    &middot; Release: <?php echo esc_html((string) ($errorMonitor['release'] ?? '')); ?>
                </p>
            </div>
        </div>
        <div class="cnm-gov-table-wrap">
            <table class="cnm-gov-table">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Type</th>
                        <th scope="col">Message (Sanitized)</th>
                        <th scope="col">Path</th>
                        <th scope="col">UTC Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentErrors)): ?>
                        <tr>
                            <td colspan="5" class="cnm-gov-empty">No recent diagnostic error events logged.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentErrors as $err): ?>
                            <tr>
                                <td class="cnm-gov-mono">#<?php echo (int) ($err['error_id'] ?? 0); ?></td>
                                <td><span class="cnm-gov-pill cnm-gov-pill--warn"><?php echo esc_html((string) ($err['error_type'] ?? '')); ?></span></td>
                                <td><?php echo esc_html((string) ($err['message'] ?? '')); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($err['page_url'] ?? '')); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($err['created_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php cnm_enqueue_print_script('js/admin-queues.js', 'cnm-admin-queues'); ?>
