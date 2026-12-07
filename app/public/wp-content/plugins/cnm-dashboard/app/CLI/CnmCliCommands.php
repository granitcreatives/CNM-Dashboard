<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\CLI;

use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Services\Media\BulkPilotMediaUploaderService;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;
use CNM\Dashboard\Services\OutboxWorkerService;
use Throwable;

/**
 * WP-CLI Operational Commands for CNM Student Dashboard (`wp cnm ...`).
 *
 * Commands registered when `defined('WP_CLI') && WP_CLI`:
 * - `wp cnm migrate [--dry-run]`
 * - `wp cnm outbox run [--batch-size=25] [--lease-duration=300] [--dry-run]`
 * - `wp cnm outbox replay-failed [--limit=50] [--event-type=<type>] [--dry-run=true|--execute]`
 * - `wp cnm commerce reconcile [--limit=50] [--dry-run=true|--execute]`
 * - `wp cnm preflight [--format=table|json]`
 *
 * Every command method is also directly callable in automated PHP tests and returns
 * a structured result array without exiting the process.
 */
class CnmCliCommands
{
    protected ProductionPreflightService $preflightService;

    /** @var object|null */
    protected $wpdb;

    public function __construct(
        ?ProductionPreflightService $preflightService = null,
        $wpdb = null
    ) {
        $this->preflightService = $preflightService ?? new ProductionPreflightService();
        $this->wpdb             = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
    }

    /**
     * Register all `wp cnm` WP-CLI subcommands when running inside WP-CLI.
     */
    public static function register(): void
    {
        if (!defined('WP_CLI') || !constant('WP_CLI') || !class_exists('\WP_CLI')) {
            return;
        }

        $instance = new self();

        \WP_CLI::add_command('cnm migrate', [$instance, 'migrate']);
        \WP_CLI::add_command('cnm outbox run', [$instance, 'outbox_run']);
        \WP_CLI::add_command('cnm outbox replay-failed', [$instance, 'outbox_replay_failed']);
        \WP_CLI::add_command('cnm commerce reconcile', [$instance, 'commerce_reconcile']);
        \WP_CLI::add_command('cnm preflight', [$instance, 'preflight']);
        \WP_CLI::add_command('cnm media upload-pilot-folder', [$instance, 'media_upload_pilot_folder']);
    }

    /**
     * Run database migrations via `TableInstaller::install()` and print active schema version.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Inspect current vs target schema version without running migrations.
     *
     * @param array<int, string>    $args
     * @param array<string, mixed>  $assocArgs
     * @return array<string, mixed>
     */
    public function migrate(array $args = [], array $assocArgs = []): array
    {
        $dryRun = $this->parseBoolFlag($assocArgs, 'dry-run', false);
        $targetVersion = TableInstaller::TARGET_SCHEMA_VERSION;
        $versionManager = new VersionManager();
        $previousVersion = $versionManager->getCurrentVersion();

        if (!$dryRun) {
            TableInstaller::install();
        }

        $currentVersion = $versionManager->getCurrentVersion();
        $inSync = ($currentVersion === $targetVersion);

        $message = $dryRun
            ? sprintf('Migration dry-run: current=%s, target=%s, in_sync=%s', $currentVersion, $targetVersion, $inSync ? 'yes' : 'no')
            : sprintf('CNM schema migration complete: previous=%s, current=%s, target=%s', $previousVersion, $currentVersion, $targetVersion);

        $this->emitCliMessage($inSync ? 'success' : 'warning', $message);

        return [
            'success'          => $dryRun ? true : $inSync,
            'dry_run'          => $dryRun,
            'previous_version' => $previousVersion,
            'current_version'  => $currentVersion,
            'target_version'   => $targetVersion,
            'in_sync'          => $inSync,
            'message'          => $message,
        ];
    }

    /**
     * Run one bounded batch of `OutboxWorkerService`.
     *
     * ## OPTIONS
     *
     * [--batch-size=<n>]
     * : Maximum outbox jobs to claim in one batch (1..200). Default: 25.
     *
     * [--lease-duration=<seconds>]
     * : Job lease timeout in seconds (30..3600). Default: 300.
     *
     * [--dry-run]
     * : Count due pending outbox jobs without claiming or executing them.
     *
     * @param array<int, string>    $args
     * @param array<string, mixed>  $assocArgs
     * @return array<string, mixed>
     */
    public function outbox_run(array $args = [], array $assocArgs = []): array
    {
        $batchSize = max(1, min(200, (int) ($assocArgs['batch-size'] ?? $assocArgs['batch_size'] ?? 25)));
        $leaseDuration = max(30, min(3600, (int) ($assocArgs['lease-duration'] ?? $assocArgs['lease_duration'] ?? 300)));
        $dryRun = $this->parseBoolFlag($assocArgs, 'dry-run', false);

        if ($dryRun) {
            $dueCount = 0;
            if ($this->wpdb && method_exists($this->wpdb, 'get_var')) {
                $table = $this->wpdb->prefix . 'cnm_outbox_events';
                $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
                if ($exists === $table) {
                    $now = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
                    $dueCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                        "SELECT COUNT(*) FROM `{$table}` WHERE status = %s AND scheduled_at <= %s",
                        'pending',
                        $now
                    ));
                }
            }

            $msg = sprintf('Outbox dry-run: %d due pending event(s) eligible (batch_size=%d).', $dueCount, $batchSize);
            $this->emitCliMessage('log', $msg);

            return [
                'success'        => true,
                'dry_run'        => true,
                'batch_size'     => $batchSize,
                'lease_duration' => $leaseDuration,
                'due_pending'    => $dueCount,
                'claimed'        => 0,
                'succeeded'      => 0,
                'failed'         => 0,
                'retried'        => 0,
                'jobs'           => [],
                'message'        => $msg,
            ];
        }

        $worker = new OutboxWorkerService();
        $result = $worker->runScheduledWorker($batchSize, $leaseDuration);

        $msg = sprintf(
            'Outbox batch processed: claimed=%d, succeeded=%d, retried=%d, failed=%d',
            (int) ($result['claimed'] ?? 0),
            (int) ($result['succeeded'] ?? 0),
            (int) ($result['retried'] ?? 0),
            (int) ($result['failed'] ?? 0)
        );
        $this->emitCliMessage(((int) ($result['failed'] ?? 0)) === 0 ? 'success' : 'warning', $msg);

        return array_merge([
            'success'        => true,
            'dry_run'        => false,
            'batch_size'     => $batchSize,
            'lease_duration' => $leaseDuration,
            'message'        => $msg,
        ], $result);
    }

    /**
     * Reset stuck `failed` outbox rows back to `pending`.
     * Defaults to `--dry-run=true` for operational safety; pass `--execute` or `--dry-run=false` to mutate.
     *
     * ## OPTIONS
     *
     * [--dry-run=<bool>]
     * : Preview failed rows without modifying them. Default: true.
     *
     * [--execute]
     * : Explicitly reset matched `failed` rows back to `pending`.
     *
     * [--limit=<n>]
     * : Maximum failed rows to replay (1..500). Default: 50.
     *
     * [--event-type=<type>]
     * : Optional filter for a specific outbox event_type.
     *
     * @param array<int, string>    $args
     * @param array<string, mixed>  $assocArgs
     * @return array<string, mixed>
     */
    public function outbox_replay_failed(array $args = [], array $assocArgs = []): array
    {
        $dryRun = $this->resolveSafeDryRunDefault($assocArgs);
        $limit = max(1, min(500, (int) ($assocArgs['limit'] ?? 50)));
        $eventType = isset($assocArgs['event-type'])
            ? trim((string) $assocArgs['event-type'])
            : (isset($assocArgs['event_type']) ? trim((string) $assocArgs['event_type']) : '');

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_results')) {
            return [
                'success'        => false,
                'dry_run'        => $dryRun,
                'matched_count'  => 0,
                'replayed_count' => 0,
                'replayed_ids'   => [],
                'candidates'     => [],
                'message'        => 'Database connection unavailable.',
            ];
        }

        $table = $this->wpdb->prefix . 'cnm_outbox_events';
        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return [
                'success'        => true,
                'dry_run'        => $dryRun,
                'matched_count'  => 0,
                'replayed_count' => 0,
                'replayed_ids'   => [],
                'candidates'     => [],
                'message'        => 'Outbox table does not exist.',
            ];
        }

        if ($eventType !== '') {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, event_type, student_id, attempts, max_attempts, updated_at FROM `{$table}` WHERE status = %s AND event_type = %s ORDER BY id ASC LIMIT %d",
                'failed',
                $eventType,
                $limit
            ), ARRAY_A);
        } else {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, event_type, student_id, attempts, max_attempts, updated_at FROM `{$table}` WHERE status = %s ORDER BY id ASC LIMIT %d",
                'failed',
                $limit
            ), ARRAY_A);
        }

        $rows = is_array($rows) ? $rows : [];
        $ids = array_values(array_filter(array_map(static fn(array $r): int => (int) ($r['id'] ?? 0), $rows), static fn(int $id): bool => $id > 0));

        if ($dryRun || empty($ids)) {
            $msg = sprintf(
                'Outbox replay %s: %d failed event(s) matched%s.',
                $dryRun ? 'dry-run (no rows modified)' : 'complete',
                count($ids),
                $eventType !== '' ? sprintf(' for event_type=%s', $eventType) : ''
            );
            $this->emitCliMessage('log', $msg);

            return [
                'success'        => true,
                'dry_run'        => $dryRun,
                'matched_count'  => count($ids),
                'replayed_count' => 0,
                'replayed_ids'   => [],
                'candidates'     => $rows,
                'message'        => $msg,
            ];
        }

        $now = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $params = array_merge(['pending', $now, $now, 'failed'], $ids);
        $sql = "UPDATE `{$table}`
                SET status = %s,
                    attempts = 0,
                    claimed_by = NULL,
                    claim_token = NULL,
                    claimed_at = NULL,
                    lease_expires_at = NULL,
                    scheduled_at = %s,
                    updated_at = %s
                WHERE status = %s AND id IN ({$placeholders})";

        $updated = $this->wpdb->query($this->wpdb->prepare($sql, ...$params));
        $replayedCount = ($updated === false) ? 0 : (int) $updated;

        $msg = sprintf('Replayed %d failed outbox event(s) back to pending.', $replayedCount);
        $this->emitCliMessage('success', $msg);

        return [
            'success'        => ($updated !== false),
            'dry_run'        => false,
            'matched_count'  => count($ids),
            'replayed_count' => $replayedCount,
            'replayed_ids'   => $ids,
            'candidates'     => $rows,
            'message'        => $msg,
        ];
    }

    /**
     * Report commerce orders in `reconciliation_required` state (and captured orders awaiting admission).
     * Defaults to `--dry-run=true`; pass `--execute` or `--dry-run=false` to retry idempotent admission on captured orders.
     *
     * ## OPTIONS
     *
     * [--dry-run=<bool>]
     * : Inspect reconciliation queue without mutating orders. Default: true.
     *
     * [--execute]
     * : Attempt idempotent admission retry for captured orders with pending/failed admission.
     *
     * [--limit=<n>]
     * : Maximum orders to inspect (1..500). Default: 50.
     *
     * @param array<int, string>    $args
     * @param array<string, mixed>  $assocArgs
     * @return array<string, mixed>
     */
    public function commerce_reconcile(array $args = [], array $assocArgs = []): array
    {
        $dryRun = $this->resolveSafeDryRunDefault($assocArgs);
        $limit = max(1, min(500, (int) ($assocArgs['limit'] ?? 50)));

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_results')) {
            return [
                'success'                       => false,
                'dry_run'                       => $dryRun,
                'reconciliation_required_count' => 0,
                'captured_unadmitted_count'     => 0,
                'reconciled_count'              => 0,
                'orders'                        => [],
                'actions'                       => [],
                'message'                       => 'Database connection unavailable.',
            ];
        }

        $table = $this->wpdb->prefix . 'cnm_orders';
        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return [
                'success'                       => true,
                'dry_run'                       => $dryRun,
                'reconciliation_required_count' => 0,
                'captured_unadmitted_count'     => 0,
                'reconciled_count'              => 0,
                'orders'                        => [],
                'actions'                       => [],
                'message'                       => 'Orders table does not exist.',
            ];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, order_number, student_id, offer_code, product_code, amount, currency, gateway_provider, payment_status, admission_status, updated_at
             FROM `{$table}`
             WHERE admission_status = %s
                OR payment_status = %s
                OR (payment_status = %s AND admission_status IN (%s, %s))
             ORDER BY id ASC
             LIMIT %d",
            'reconciliation_required',
            'reconciliation_required',
            'captured',
            'pending',
            'failed',
            $limit
        ), ARRAY_A);

        $rows = is_array($rows) ? $rows : [];
        $reconciliationRequiredCount = 0;
        $capturedUnadmittedCount = 0;
        foreach ($rows as $row) {
            if (($row['admission_status'] ?? '') === 'reconciliation_required' || ($row['payment_status'] ?? '') === 'reconciliation_required') {
                $reconciliationRequiredCount++;
            }
            if (($row['payment_status'] ?? '') === 'captured' && in_array((string) ($row['admission_status'] ?? ''), ['pending', 'failed'], true)) {
                $capturedUnadmittedCount++;
            }
        }

        $reconciledCount = 0;
        $actions = [];

        if (!$dryRun && !empty($rows)) {
            $admissionService = class_exists(AdmissionService::class) ? new AdmissionService() : null;
            foreach ($rows as $row) {
                $orderId = (int) ($row['id'] ?? 0);
                $paymentStatus = (string) ($row['payment_status'] ?? '');
                $admissionStatus = (string) ($row['admission_status'] ?? '');

                if ($paymentStatus === 'captured' && in_array($admissionStatus, ['pending', 'failed'], true) && $admissionService !== null && method_exists($admissionService, 'admitOrder')) {
                    try {
                        $admissionService->admitOrder($orderId);
                        $reconciledCount++;
                        $actions[] = ['order_id' => $orderId, 'order_number' => $row['order_number'], 'result' => 'admitted'];
                    } catch (Throwable $e) {
                        $actions[] = ['order_id' => $orderId, 'order_number' => $row['order_number'], 'result' => 'error', 'reason' => $e->getMessage()];
                    }
                } else {
                    $actions[] = ['order_id' => $orderId, 'order_number' => $row['order_number'], 'result' => 'manual_gateway_audit_required'];
                }
            }
        }

        $msg = sprintf(
            'Commerce reconcile %s: reconciliation_required=%d, captured_unadmitted=%d, reconciled=%d',
            $dryRun ? '(dry-run)' : '(execute)',
            $reconciliationRequiredCount,
            $capturedUnadmittedCount,
            $reconciledCount
        );
        $this->emitCliMessage(($reconciliationRequiredCount === 0 && $capturedUnadmittedCount === 0) ? 'success' : 'warning', $msg);

        return [
            'success'                       => true,
            'dry_run'                       => $dryRun,
            'reconciliation_required_count' => $reconciliationRequiredCount,
            'captured_unadmitted_count'     => $capturedUnadmittedCount,
            'reconciled_count'              => $reconciledCount,
            'orders'                        => $rows,
            'actions'                       => $actions,
            'message'                       => $msg,
        ];
    }

    /**
     * Print `ProductionPreflightService` checklist table (zero raw secrets).
     *
     * ## OPTIONS
     *
     * [--format=<table|json>]
     * : Output format. Default: table.
     *
     * [--strict]
     * : Fail with non-zero exit code (`strict_passed = false`, `exit_code = 1`) when any required production check fails.
     *
     * @param array<int|string, mixed> $args
     * @param array<string, mixed>     $assocArgs
     * @return array<string, mixed>
     */
    public function preflight(array $args = [], array $assocArgs = []): array
    {
        // Support direct PHP callers passing associative options in `$args` (e.g. `preflight(['strict' => true])`)
        // as well as standard WP-CLI `preflight($positionalArgs, $assocArgs)`.
        $mergedAssoc = $assocArgs;
        foreach ($args as $k => $v) {
            if (is_string($k) && !array_key_exists($k, $mergedAssoc)) {
                $mergedAssoc[$k] = $v;
            } elseif ($v === '--strict') {
                $mergedAssoc['strict'] = true;
            }
        }

        $format = strtolower(trim((string) ($mergedAssoc['format'] ?? 'table')));
        $strict = $this->parseBoolFlag($mergedAssoc, 'strict', false);
        $report = $this->preflightService->evaluatePreflight();
        $table = $this->formatPreflightTable($report);

        $summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];
        $failedCritical = (int) ($summary['failed_critical'] ?? 0);
        $failedWarning = (int) ($summary['failed_warning'] ?? 0);
        $status = (string) ($report['status'] ?? '');
        $strictPassed = ($status === ProductionPreflightService::STATUS_READY && $failedCritical === 0 && $failedWarning === 0);
        $exitCode = ($strict && !$strictPassed) ? 1 : 0;

        if (defined('WP_CLI') && constant('WP_CLI') && class_exists('\WP_CLI')) {
            if ($format === 'json') {
                $payload = array_merge($report, [
                    'strict'        => $strict,
                    'strict_passed' => $strictPassed,
                    'exit_code'     => $exitCode,
                ]);
                $encoded = function_exists('wp_json_encode') ? wp_json_encode($payload, JSON_PRETTY_PRINT) : json_encode($payload, JSON_PRETTY_PRINT);
                \WP_CLI::line(is_string($encoded) ? $encoded : '{}');
            } else {
                \WP_CLI::line($table);
            }

            if ($strict && !$strictPassed) {
                \WP_CLI::error(
                    sprintf(
                        'CNM Production Preflight (--strict) FAILED: status=%s, critical=%d, warning=%d.',
                        strtoupper($status),
                        $failedCritical,
                        $failedWarning
                    ),
                    true
                );
            }
        }

        return array_merge($report, [
            'success'         => !$strict || $strictPassed,
            'strict'          => $strict,
            'strict_passed'   => $strictPassed,
            'exit_code'       => $exitCode,
            'format'          => $format,
            'formatted_table' => $table,
        ]);
    }

    /**
     * Batch-match and upload real HD lecture videos from a folder (or single explicit file)
     * across the 35 canonical High-Yield pilot chapters.
     *
     * ## OPTIONS
     *
     * [<dir>]
     * : Folder containing recorded chapter video files (optional if --file & --lesson-id are provided).
     *
     * [--mode=<auto|cloud|local>]
     * : Upload mode: auto (cloud if configured, else local), cloud (direct HLS), or local (protected_resources/videos). Default: auto.
     *
     * [--dry-run]
     * : Preview matching and actions without modifying DB or disk (default unless --execute or --dry-run=false).
     *
     * [--execute]
     * : Actually copy/upload videos and update wp_cnm_course_lessons.
     *
     * [--overwrite]
     * : Replace existing real HD videos on matched chapters.
     *
     * [--file=<path>]
     * : Attach one explicit video file (requires --lesson-id).
     *
     * [--lesson-id=<id>]
     * : Explicit pilot lesson ID to pair with --file.
     *
     * [--format=<table|json>]
     * : Output format. Default: table.
     *
     * @param array<int|string, mixed> $args
     * @param array<string, mixed>     $assocArgs
     * @return array<string, mixed>
     */
    public function media_upload_pilot_folder(array $args = [], array $assocArgs = []): array
    {
        $dryRun    = $this->resolveSafeDryRunDefault($assocArgs);
        $overwrite = $this->parseBoolFlag($assocArgs, 'overwrite', false);
        $mode      = strtolower(trim((string) ($assocArgs['mode'] ?? 'auto')));
        $format    = strtolower(trim((string) ($assocArgs['format'] ?? 'table')));
        $singleFile = trim((string) ($assocArgs['file'] ?? ''));
        $lessonId   = (int) ($assocArgs['lesson-id'] ?? $assocArgs['lesson_id'] ?? 0);
        $dir        = trim((string) ($assocArgs['dir'] ?? ($args[0] ?? '')));

        $uploader = new BulkPilotMediaUploaderService($this->wpdb);

        if ($singleFile !== '' || $lessonId > 0) {
            $result = $uploader->attachSingleFile($singleFile, $lessonId, $mode, $dryRun, $overwrite);
        } else {
            if ($dir === '') {
                $result = [
                    'success' => false,
                    'error'   => 'Source directory <dir> (or --file=<path> --lesson-id=<id>) is required.',
                ];
            } else {
                $result = $uploader->processFolder($dir, [
                    'mode'      => $mode,
                    'dry_run'   => $dryRun,
                    'overwrite' => $overwrite,
                ]);
            }
        }

        if (defined('WP_CLI') && constant('WP_CLI') && class_exists('\WP_CLI')) {
            if ($format === 'json') {
                $encoded = function_exists('wp_json_encode') ? wp_json_encode($result, JSON_PRETTY_PRINT) : json_encode($result, JSON_PRETTY_PRINT);
                \WP_CLI::line(is_string($encoded) ? $encoded : '{}');
            } else {
                $msg = (string) ($result['message'] ?? $result['error'] ?? $result['reason'] ?? 'Done.');
                if (!empty($result['success'])) {
                    \WP_CLI::success($msg);
                } else {
                    \WP_CLI::error($msg, true);
                }
            }
        } elseif (!empty($result['message'])) {
            $this->emitCliMessage(!empty($result['success']) ? 'success' : 'warning', (string) $result['message']);
        }

        return $result;
    }

    /**
     * Render a clean plain-text ASCII checklist table from a preflight scorecard.
     *
     * @param array<string, mixed> $report
     */
    public function formatPreflightTable(array $report): string
    {
        $lines = [];
        $summary = $report['summary'] ?? [];
        $lines[] = sprintf(
            'CNM Production Preflight [%s] | env=%s | schema=%s/%s | score=%s%% (%d/%d passed, %d critical, %d warning)',
            strtoupper((string) ($report['status'] ?? 'unknown')),
            (string) ($report['environment'] ?? 'unknown'),
            (string) ($report['schema_current'] ?? 'none'),
            (string) ($report['schema_target'] ?? 'unknown'),
            (string) ($summary['score_percent'] ?? 0),
            (int) ($summary['passed'] ?? 0),
            (int) ($summary['total'] ?? 0),
            (int) ($summary['failed_critical'] ?? 0),
            (int) ($summary['failed_warning'] ?? 0)
        );
        $lines[] = str_repeat('-', 110);
        $lines[] = sprintf('%-12s | %-34s | %-8s | %-11s | %-6s | %s', 'GROUP', 'CHECK', 'SEVERITY', 'STATUS', 'PASS', 'ACTION');
        $lines[] = str_repeat('-', 110);

        foreach (($report['checks'] ?? []) as $check) {
            $lines[] = sprintf(
                '%-12s | %-34s | %-8s | %-11s | %-6s | %s',
                substr((string) ($check['group'] ?? ''), 0, 12),
                substr((string) ($check['label'] ?? ''), 0, 34),
                substr((string) ($check['severity'] ?? ''), 0, 8),
                substr((string) ($check['status'] ?? ''), 0, 11),
                !empty($check['passed']) ? 'PASS' : 'FAIL',
                (string) ($check['action'] ?? '')
            );
        }

        $lines[] = str_repeat('-', 110);
        return implode("\n", $lines);
    }

    /**
     * Resolve safe default dry-run behavior (`true` unless `--execute` or `--dry-run=false` is explicitly given).
     *
     * @param array<string, mixed> $assocArgs
     */
    protected function resolveSafeDryRunDefault(array $assocArgs): bool
    {
        if (array_key_exists('execute', $assocArgs)) {
            $exec = $this->parseBoolFlag($assocArgs, 'execute', true);
            if ($exec) {
                return false;
            }
        }

        if (array_key_exists('dry-run', $assocArgs)) {
            return $this->parseBoolFlag($assocArgs, 'dry-run', true);
        }
        if (array_key_exists('dry_run', $assocArgs)) {
            return $this->parseBoolFlag($assocArgs, 'dry_run', true);
        }

        return true;
    }

    /**
     * Parse boolean WP-CLI flag (`--flag`, `--flag=true`, `--flag=false`, `--flag=0`, `--flag=1`).
     *
     * @param array<string, mixed> $assocArgs
     */
    protected function parseBoolFlag(array $assocArgs, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $assocArgs)) {
            return $default;
        }
        $val = $assocArgs[$key];
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val)) {
            return $val !== 0;
        }
        $str = strtolower(trim((string) $val));
        if (in_array($str, ['false', '0', 'no', 'off'], true)) {
            return false;
        }
        if (in_array($str, ['true', '1', 'yes', 'on', ''], true)) {
            return true;
        }
        return $default;
    }

    /**
     * Emit output to WP-CLI when active; silent no-op during non-WP-CLI PHP calls.
     */
    protected function emitCliMessage(string $level, string $message): void
    {
        if (!defined('WP_CLI') || !constant('WP_CLI') || !class_exists('\WP_CLI')) {
            return;
        }
        if ($level === 'success') {
            \WP_CLI::success($message);
        } elseif ($level === 'warning') {
            \WP_CLI::warning($message);
        } else {
            \WP_CLI::log($message);
        }
    }
}
