<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use CNM\Dashboard\Services\OutboxWorkerService;
use Throwable;

/**
 * Outbox, WP-Cron & Commerce Reconciliation Queue Health Service.
 *
 * Powers `/admin/queues` and `/wp-json/cnm-dashboard/v1/ops/queues*`.
 */
class QueueHealthService
{
    /** @var object|null */
    protected $wpdb;

    protected AdminAuditService $audit;

    public function __construct($wpdb = null, ?AdminAuditService $audit = null)
    {
        $this->wpdb  = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        $this->audit = $audit ?? new AdminAuditService($this->wpdb);
    }

    /**
     * Gather comprehensive live snapshot of outbox, WP-Cron, and reconciliation queues.
     *
     * @return array<string, mixed>
     */
    public function getQueueSnapshot(int $limit = 30): array
    {
        $limit = max(5, min(100, $limit));
        $outbox = $this->inspectOutboxQueue($limit);
        $cron   = $this->inspectCronSchedule();
        $reconcile = $this->inspectCommerceReconciliation(min(20, $limit));

        return [
            'checked_at'     => gmdate('c'),
            'outbox'         => $outbox,
            'cron'           => $cron,
            'reconciliation' => $reconcile,
        ];
    }

    /**
     * Reset failed/dead-letter outbox row(s) back to `pending` (`attempts = 0`) safely.
     *
     * @return array{success: bool, replayed_count: int, replayed_ids: array<int, int>, message: string}
     */
    public function replayFailedOutbox(?int $eventId = null, ?string $eventType = null, int $limit = 25): array
    {
        $limit = max(1, min(200, $limit));
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_col')) {
            return ['success' => false, 'replayed_count' => 0, 'replayed_ids' => [], 'message' => 'Database unavailable.'];
        }

        $table = $this->wpdb->prefix . 'cnm_outbox_events';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['success' => false, 'replayed_count' => 0, 'replayed_ids' => [], 'message' => 'Outbox table not found.'];
        }

        if ($eventId !== null && $eventId > 0) {
            $ids = $this->wpdb->get_col($this->wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE id = %d AND status IN ('failed', 'dead_letter')",
                $eventId
            )) ?: [];
        } elseif ($eventType !== null && trim($eventType) !== '') {
            $ids = $this->wpdb->get_col($this->wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE status IN ('failed', 'dead_letter') AND event_type = %s ORDER BY id ASC LIMIT %d",
                sanitize_text_field($eventType),
                $limit
            )) ?: [];
        } else {
            $ids = $this->wpdb->get_col($this->wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE status IN ('failed', 'dead_letter') ORDER BY id ASC LIMIT %d",
                $limit
            )) ?: [];
        }

        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if (empty($ids)) {
            return [
                'success'        => true,
                'replayed_count' => 0,
                'replayed_ids'   => [],
                'message'        => 'No matching failed outbox events to replay.',
            ];
        }

        $now = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $params = array_merge(['pending', $now, $now], $ids);
        $sql = "UPDATE `{$table}`
                SET status = %s,
                    attempts = 0,
                    claimed_by = NULL,
                    claim_token = NULL,
                    claimed_at = NULL,
                    lease_expires_at = NULL,
                    scheduled_at = %s,
                    updated_at = %s
                WHERE id IN ({$placeholders})";

        $updated = $this->wpdb->query($this->wpdb->prepare($sql, ...$params));
        $replayed = $updated === false ? 0 : (int) $updated;

        $this->invalidateCaches();
        $this->audit->record('ops.queue_replay', [
            'category'    => 'ops',
            'target_type' => 'outbox_event',
            'target_id'   => $eventId ?? ($ids[0] ?? 0),
            'summary'     => sprintf('Replayed %d failed outbox event(s) back to pending', $replayed),
            'details'     => [
                'replayed_ids' => $ids,
                'event_type'   => $eventType,
            ],
            'dedup_key'   => 'queue_replay_' . implode('_', $ids),
        ]);

        return [
            'success'        => ($updated !== false),
            'replayed_count' => $replayed,
            'replayed_ids'   => $ids,
            'message'        => sprintf('Re-queued %d failed outbox event(s) to pending.', $replayed),
        ];
    }

    /**
     * Execute one bounded OutboxWorkerService batch safely and audit the run.
     *
     * @return array<string, mixed>
     */
    public function runOutboxWorkerBatch(int $batchSize = 25): array
    {
        $batchSize = max(1, min(100, $batchSize));
        $worker = new OutboxWorkerService();
        $result = $worker->runScheduledWorker($batchSize, 300);

        $this->invalidateCaches();
        $this->audit->record('ops.queue_worker_run', [
            'category'    => 'ops',
            'target_type' => 'outbox_event',
            'target_id'   => 0,
            'summary'     => sprintf(
                'Manual outbox worker run: claimed=%d, succeeded=%d, retried=%d, failed=%d',
                (int) ($result['claimed'] ?? 0),
                (int) ($result['succeeded'] ?? 0),
                (int) ($result['retried'] ?? 0),
                (int) ($result['failed'] ?? 0)
            ),
            'details'     => [
                'batch_size' => $batchSize,
                'claimed'    => (int) ($result['claimed'] ?? 0),
                'succeeded'  => (int) ($result['succeeded'] ?? 0),
                'retried'    => (int) ($result['retried'] ?? 0),
                'failed'     => (int) ($result['failed'] ?? 0),
            ],
            'dedup_key'   => 'queue_worker_run_' . time(),
        ]);

        return array_merge(['success' => true, 'batch_size' => $batchSize], $result);
    }

    /**
     * Release expired processing leases back to `pending` safely.
     */
    public function releaseStaleLeases(): int
    {
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return 0;
        }
        $table = $this->wpdb->prefix . 'cnm_outbox_events';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }
        $now = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
        $updated = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE `{$table}`
             SET status = 'pending',
                 claimed_by = NULL,
                 claim_token = NULL,
                 claimed_at = NULL,
                 lease_expires_at = NULL,
                 updated_at = %s
             WHERE status = 'processing' AND lease_expires_at IS NOT NULL AND lease_expires_at < %s",
            $now,
            $now
        ));
        $count = $updated === false ? 0 : (int) $updated;
        if ($count > 0) {
            $this->invalidateCaches();
            $this->audit->record('ops.queue_release_leases', [
                'category'    => 'ops',
                'target_type' => 'outbox_event',
                'target_id'   => 0,
                'summary'     => sprintf('Released %d stale processing lease(s) back to pending', $count),
                'details'     => ['released_count' => $count],
                'dedup_key'   => 'queue_release_leases_' . $count,
            ]);
        }
        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    protected function inspectOutboxQueue(int $limit): array
    {
        $summary = [
            'table_exists' => false,
            'pending'      => 0,
            'due_now'      => 0,
            'processing'   => 0,
            'stale_leases' => 0,
            'completed'    => 0,
            'failed'       => 0,
            'total'        => 0,
        ];

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return ['summary' => $summary, 'failed_jobs' => [], 'recent_jobs' => []];
        }

        $table = $this->wpdb->prefix . 'cnm_outbox_events';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['summary' => $summary, 'failed_jobs' => [], 'recent_jobs' => []];
        }
        $summary['table_exists'] = true;

        $counts = $this->wpdb->get_results("SELECT status, COUNT(*) AS cnt FROM `{$table}` GROUP BY status", ARRAY_A) ?: [];
        foreach ($counts as $c) {
            $st = (string) ($c['status'] ?? '');
            $n  = (int) ($c['cnt'] ?? 0);
            $summary['total'] += $n;
            if ($st === 'dead_letter') {
                $summary['failed'] += $n;
            } elseif (isset($summary[$st])) {
                $summary[$st] += $n;
            }
        }

        $now = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
        $summary['due_now'] = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE status = 'pending' AND scheduled_at <= %s",
            $now
        ));
        $summary['stale_leases'] = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE status = 'processing' AND lease_expires_at IS NOT NULL AND lease_expires_at < %s",
            $now
        ));

        $failedJobs = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, event_uuid, action_id, student_id, event_type, status, attempts, max_attempts, last_error, scheduled_at, updated_at
             FROM `{$table}`
             WHERE status IN ('failed', 'dead_letter')
             ORDER BY id DESC
             LIMIT %d",
            $limit
        ), ARRAY_A) ?: [];

        $recentJobs = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, event_uuid, student_id, event_type, status, attempts, max_attempts, last_error, scheduled_at, updated_at
             FROM `{$table}`
             ORDER BY id DESC
             LIMIT %d",
            $limit
        ), ARRAY_A) ?: [];

        return [
            'summary'     => $summary,
            'failed_jobs' => $failedJobs,
            'recent_jobs' => $recentJobs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function inspectCronSchedule(): array
    {
        $now = time();
        $outboxHook = OutboxWorkerService::CRON_HOOK;
        $nextOutbox = function_exists('wp_next_scheduled') ? wp_next_scheduled($outboxHook) : false;
        $jobs = [];
        $overdueCount = 0;

        if (function_exists('_get_cron_array')) {
            $cron = _get_cron_array();
            if (is_array($cron)) {
                foreach ($cron as $ts => $hooks) {
                    if (!is_numeric($ts) || !is_array($hooks)) {
                        continue;
                    }
                    $tsInt = (int) $ts;
                    foreach ($hooks as $hookName => $instances) {
                        if (!is_string($hookName) || !is_array($instances)) {
                            continue;
                        }
                        if (!str_starts_with($hookName, 'cnm_') && count($jobs) >= 20) {
                            continue;
                        }
                        $isOverdue = ($tsInt < ($now - 300));
                        if ($isOverdue && str_starts_with($hookName, 'cnm_')) {
                            $overdueCount++;
                        }
                        foreach ($instances as $sig => $meta) {
                            $jobs[] = [
                                'hook'          => $hookName,
                                'is_cnm'        => str_starts_with($hookName, 'cnm_'),
                                'schedule'      => is_array($meta) ? (string) ($meta['schedule'] ?? 'single') : 'single',
                                'next_run_ts'   => $tsInt,
                                'next_run_utc'  => gmdate('Y-m-d H:i:s', $tsInt),
                                'overdue'       => $isOverdue,
                            ];
                        }
                    }
                }
            }
        }

        usort($jobs, static fn(array $a, array $b): int => ($a['next_run_ts'] <=> $b['next_run_ts']));

        return [
            'disable_wp_cron'   => defined('DISABLE_WP_CRON') && (bool) constant('DISABLE_WP_CRON'),
            'outbox_scheduled'  => ($nextOutbox !== false),
            'outbox_next_run'   => $nextOutbox !== false ? gmdate('Y-m-d H:i:s', (int) $nextOutbox) : null,
            'overdue_cnm_count' => $overdueCount,
            'jobs'              => array_slice($jobs, 0, 30),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function inspectCommerceReconciliation(int $limit): array
    {
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return ['count' => 0, 'orders' => []];
        }
        $table = $this->wpdb->prefix . 'cnm_orders';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['count' => 0, 'orders' => []];
        }
        $count = (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE payment_status = 'reconciliation_required' OR admission_status IN ('reconciliation_required', 'failed')"
        );
        $orders = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, order_number, student_id, product_code, amount, payment_status, admission_status, updated_at
             FROM `{$table}`
             WHERE payment_status = 'reconciliation_required' OR admission_status IN ('reconciliation_required', 'failed')
             ORDER BY id DESC
             LIMIT %d",
            $limit
        ), ARRAY_A) ?: [];

        return [
            'count'  => $count,
            'orders' => $orders,
        ];
    }

    protected function invalidateCaches(): void
    {
        if (function_exists('delete_transient')) {
            delete_transient('cnm_ops_alerts_v1');
            delete_transient('cnm_admin_nav_badges_v1');
        }
    }
}
