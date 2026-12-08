<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use CNM\Dashboard\Services\OutboxWorkerService;

/**
 * Automated Operational Threshold & Alert Evaluator.
 *
 * Evaluates failed payment spikes, outbox dead-letter/failed thresholds, stuck admissions,
 * overdue cron workers, and server error spikes, surfacing actionable alerts on `/admin`,
 * `/admin/preflight`, and `/admin/queues`.
 */
class OpsAlertService
{
    public const TRANSIENT_KEY = 'cnm_ops_alerts_v1';
    public const TRANSIENT_TTL = 60;

    public const DEFAULT_DEAD_LETTER_CRIT    = 5;
    public const DEFAULT_FAILED_PAYMENT_CRIT = 5;
    public const DEFAULT_FAILED_PAYMENT_WARN = 3;
    public const DEFAULT_ERROR_SPIKE_CRIT    = 10;
    public const DEFAULT_CRON_OVERDUE_SEC    = 900;

    /** @var object|null */
    protected $wpdb;

    /** @var array<string, mixed>|null */
    protected ?array $metricOverrides;

    /**
     * @param object|null               $wpdb
     * @param array<string, mixed>|null $metricOverrides Optional overrides for deterministic unit tests
     */
    public function __construct($wpdb = null, ?array $metricOverrides = null)
    {
        $this->wpdb            = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        $this->metricOverrides = $metricOverrides;
    }

    /**
     * Evaluate all operational alert rules (cached briefly unless $forceFresh is true).
     *
     * @return array{
     *   status: string,
     *   critical_count: int,
     *   warning_count: int,
     *   total_count: int,
     *   alerts: array<int, array<string, mixed>>,
     *   metrics: array<string, int>,
     *   evaluated_at: string
     * }
     */
    public function evaluateAlerts(bool $forceFresh = false): array
    {
        if (!$forceFresh && $this->metricOverrides === null && function_exists('get_transient')) {
            $cached = get_transient(self::TRANSIENT_KEY);
            if (is_array($cached) && isset($cached['alerts'], $cached['status'])) {
                return $cached;
            }
        }

        $metrics = $this->collectMetrics();
        $alerts  = [];

        $deadLetterCrit = $this->resolveThreshold('CNM_OPS_OUTBOX_DEAD_LETTER_THRESHOLD', self::DEFAULT_DEAD_LETTER_CRIT);
        $failedPayCrit  = $this->resolveThreshold('CNM_OPS_FAILED_PAYMENT_THRESHOLD', self::DEFAULT_FAILED_PAYMENT_CRIT);
        $errorSpikeCrit = $this->resolveThreshold('CNM_OPS_ERROR_SPIKE_THRESHOLD', self::DEFAULT_ERROR_SPIKE_CRIT);

        // 1. Outbox dead-letter / failed events threshold
        $failedOutbox = (int) ($metrics['failed_outbox'] ?? 0);
        if ($failedOutbox >= $deadLetterCrit) {
            $alerts[] = $this->makeAlert(
                'outbox_dead_letter_threshold',
                'critical',
                sprintf('Outbox Dead-Letter Threshold Exceeded (%d failed)', $failedOutbox),
                sprintf('%d transactional outbox event(s) are in failed/dead-letter state (critical threshold >= %d).', $failedOutbox, $deadLetterCrit),
                $failedOutbox,
                $deadLetterCrit,
                '/admin/queues',
                'Inspect & Replay Queues'
            );
        } elseif ($failedOutbox > 0) {
            $alerts[] = $this->makeAlert(
                'outbox_failed_nonzero',
                'warning',
                sprintf('Failed Outbox Events Pending Replay (%d)', $failedOutbox),
                sprintf('%d transactional outbox event(s) require inspection or replay.', $failedOutbox),
                $failedOutbox,
                1,
                '/admin/queues',
                'Open Queue Monitor'
            );
        }

        // 2. Failed payment spike (last 24h)
        $failedPayments24h = (int) ($metrics['failed_payments_24h'] ?? 0);
        if ($failedPayments24h >= $failedPayCrit) {
            $alerts[] = $this->makeAlert(
                'failed_payment_spike',
                'critical',
                sprintf('Failed Payment Spike Detected (%d in 24h)', $failedPayments24h),
                sprintf('%d order payment failures recorded in the last 24 hours (threshold >= %d). Check Razorpay gateway & webhook logs.', $failedPayments24h, $failedPayCrit),
                $failedPayments24h,
                $failedPayCrit,
                '/admin/orders',
                'Inspect Admission Ledger'
            );
        } elseif ($failedPayments24h >= self::DEFAULT_FAILED_PAYMENT_WARN) {
            $alerts[] = $this->makeAlert(
                'failed_payment_elevated',
                'warning',
                sprintf('Elevated Payment Failures (%d in 24h)', $failedPayments24h),
                sprintf('%d failed payment order(s) recorded in the last 24 hours.', $failedPayments24h),
                $failedPayments24h,
                self::DEFAULT_FAILED_PAYMENT_WARN,
                '/admin/orders',
                'Review Orders'
            );
        }

        // 3. Commerce reconciliation / stuck admissions
        $reconcileCount = (int) ($metrics['reconciliation_required'] ?? 0);
        if ($reconcileCount > 0) {
            $sev = $reconcileCount >= 3 ? 'critical' : 'warning';
            $alerts[] = $this->makeAlert(
                'commerce_reconciliation_backlog',
                $sev,
                sprintf('Commerce Reconciliation Backlog (%d order%s)', $reconcileCount, $reconcileCount === 1 ? '' : 's'),
                sprintf('%d captured order(s) have incomplete or failed student admission provisioning.', $reconcileCount),
                $reconcileCount,
                1,
                '/admin/orders',
                'Reconcile Admissions'
            );
        }

        // 4. Stale processing leases or overdue outbox cron
        $staleLeases = (int) ($metrics['stale_leases'] ?? 0);
        if ($staleLeases > 0) {
            $alerts[] = $this->makeAlert(
                'outbox_stale_leases',
                'warning',
                sprintf('Stale Outbox Worker Leases (%d)', $staleLeases),
                sprintf('%d outbox job(s) are stuck in processing with expired leases.', $staleLeases),
                $staleLeases,
                1,
                '/admin/queues',
                'Release Stale Leases'
            );
        }

        $cronOverdueSec = (int) ($metrics['outbox_cron_overdue_sec'] ?? 0);
        if ($cronOverdueSec > self::DEFAULT_CRON_OVERDUE_SEC) {
            $alerts[] = $this->makeAlert(
                'outbox_cron_overdue',
                'warning',
                'Outbox Cron Worker Overdue',
                sprintf('Scheduled %s job is overdue by %d minute(s). Verify WP-Cron / OS crontab.', OutboxWorkerService::CRON_HOOK, (int) round($cronOverdueSec / 60)),
                $cronOverdueSec,
                self::DEFAULT_CRON_OVERDUE_SEC,
                '/admin/queues',
                'Check Cron Health'
            );
        }

        // 5. Server error spike (last 1h)
        $errors1h = (int) ($metrics['errors_1h'] ?? 0);
        if ($errors1h >= $errorSpikeCrit) {
            $alerts[] = $this->makeAlert(
                'server_error_spike',
                'critical',
                sprintf('Error Rate Spike (%d errors in 1h)', $errors1h),
                sprintf('%d error log entries captured in the last 60 minutes (threshold >= %d).', $errors1h, $errorSpikeCrit),
                $errors1h,
                $errorSpikeCrit,
                '/admin/queues',
                'Inspect Error Diagnostics'
            );
        }

        $critCount = 0;
        $warnCount = 0;
        foreach ($alerts as $a) {
            if (($a['severity'] ?? '') === 'critical') {
                $critCount++;
            } else {
                $warnCount++;
            }
        }

        $status = $critCount > 0 ? 'critical' : ($warnCount > 0 ? 'warning' : 'healthy');

        $result = [
            'status'         => $status,
            'critical_count' => $critCount,
            'warning_count'  => $warnCount,
            'total_count'    => count($alerts),
            'alerts'         => $alerts,
            'metrics'        => $metrics,
            'evaluated_at'   => gmdate('c'),
        ];

        if ($this->metricOverrides === null && function_exists('set_transient')) {
            set_transient(self::TRANSIENT_KEY, $result, self::TRANSIENT_TTL);
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    protected function collectMetrics(): array
    {
        if ($this->metricOverrides !== null) {
            return [
                'failed_outbox'           => (int) ($this->metricOverrides['failed_outbox'] ?? 0),
                'stale_leases'            => (int) ($this->metricOverrides['stale_leases'] ?? 0),
                'failed_payments_24h'     => (int) ($this->metricOverrides['failed_payments_24h'] ?? 0),
                'reconciliation_required' => (int) ($this->metricOverrides['reconciliation_required'] ?? 0),
                'errors_1h'               => (int) ($this->metricOverrides['errors_1h'] ?? 0),
                'outbox_cron_overdue_sec' => (int) ($this->metricOverrides['outbox_cron_overdue_sec'] ?? 0),
            ];
        }

        $metrics = [
            'failed_outbox'           => 0,
            'stale_leases'            => 0,
            'failed_payments_24h'     => 0,
            'reconciliation_required' => 0,
            'errors_1h'               => 0,
            'outbox_cron_overdue_sec' => 0,
        ];

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return $metrics;
        }

        $prev = method_exists($this->wpdb, 'suppress_errors') ? $this->wpdb->suppress_errors(true) : false;
        try {
            $like = $this->wpdb->esc_like($this->wpdb->prefix . 'cnm_') . '%';
            $tables = $this->wpdb->get_col($this->wpdb->prepare('SHOW TABLES LIKE %s', $like)) ?: [];
            $tableSet = array_fill_keys($tables, true);

            $outboxTable = $this->wpdb->prefix . 'cnm_outbox_events';
            if (isset($tableSet[$outboxTable])) {
                $metrics['failed_outbox'] = (int) $this->wpdb->get_var(
                    "SELECT COUNT(*) FROM `{$outboxTable}` WHERE status IN ('failed', 'dead_letter')"
                );
                $nowLocal = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
                $metrics['stale_leases'] = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM `{$outboxTable}` WHERE status = 'processing' AND lease_expires_at IS NOT NULL AND lease_expires_at < %s",
                    $nowLocal
                ));
            }

            $ordersTable = $this->wpdb->prefix . 'cnm_orders';
            if (isset($tableSet[$ordersTable])) {
                $since24h = gmdate('Y-m-d H:i:s', time() - 86400);
                $metrics['failed_payments_24h'] = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM `{$ordersTable}` WHERE payment_status IN ('failed', 'disputed') AND updated_at >= %s",
                    $since24h
                ));
                $metrics['reconciliation_required'] = (int) $this->wpdb->get_var(
                    "SELECT COUNT(*) FROM `{$ordersTable}` WHERE payment_status = 'reconciliation_required' OR admission_status IN ('reconciliation_required', 'failed')"
                );
            }

            $errTable = $this->wpdb->prefix . 'cnm_error_logs';
            if (isset($tableSet[$errTable])) {
                $since1h = gmdate('Y-m-d H:i:s', time() - 3600);
                $metrics['errors_1h'] = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM `{$errTable}` WHERE created_at >= %s",
                    $since1h
                ));
            }
        } finally {
            if (method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($prev);
            }
        }

        if (function_exists('wp_next_scheduled')) {
            $nextTs = wp_next_scheduled(OutboxWorkerService::CRON_HOOK);
            if ($nextTs !== false && $nextTs < time()) {
                $metrics['outbox_cron_overdue_sec'] = max(0, time() - (int) $nextTs);
            }
        }

        return $metrics;
    }

    /**
     * @return array<string, mixed>
     */
    protected function makeAlert(
        string $id,
        string $severity,
        string $title,
        string $detail,
        int $metricValue,
        int $threshold,
        string $actionPath,
        string $actionLabel
    ): array {
        return [
            'id'           => $id,
            'severity'     => $severity,
            'title'        => $title,
            'detail'       => $detail,
            'metric_value' => $metricValue,
            'threshold'    => $threshold,
            'action_url'   => function_exists('home_url') ? home_url($actionPath) : $actionPath,
            'action_label' => $actionLabel,
        ];
    }

    protected function resolveThreshold(string $constName, int $default): int
    {
        if (defined($constName)) {
            $val = (int) constant($constName);
            return $val > 0 ? $val : $default;
        }
        return $default;
    }
}
