<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

use CNM\Dashboard\Exceptions\ActionConflictException;
use Throwable;
use Exception;

/**
 * Service managing transactional outbox event queuing, stable action identity validation,
 * bounded worker batch claims, lease expiry recovery, retries with exponential backoff,
 * and durable background job execution.
 */
class OutboxWorkerService {
    public const CRON_HOOK = 'cnm_process_outbox_events';
    public const CRON_INTERVAL = 'every_minute';

    protected $wpdb;
    protected string $tableName;

    /**
     * Callbacks executed after consumer transaction commits.
     * @var array<callable>
     */
    protected array $consumerPostCommitCallbacks = [];

    /**
     * Callbacks executed after consumer transaction rolls back.
     * @var array<callable>
     */
    protected array $consumerPostRollbackCallbacks = [];

    public function registerConsumerPostCommitCallback(callable $callback): void {
        $this->consumerPostCommitCallbacks[] = $callback;
    }

    public function registerConsumerPostRollbackCallback(callable $callback): void {
        $this->consumerPostRollbackCallbacks[] = $callback;
    }

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->tableName = $this->wpdb->prefix . 'cnm_outbox_events';
    }

    /**
     * Register WordPress Cron schedule and hook listeners.
     */
    public function registerScheduleHook(): void {
        add_filter('cron_schedules', function(array $schedules): array {
            if (!isset($schedules[self::CRON_INTERVAL])) {
                $schedules[self::CRON_INTERVAL] = [
                    'interval' => 60,
                    'display'  => 'Every Minute',
                ];
            }
            return $schedules;
        });

        add_action(self::CRON_HOOK, function(...$args) {
            $options = (!empty($args[0]) && is_array($args[0])) ? $args[0] : [];
            $options = apply_filters('cnm_outbox_worker_options', $options);
            $batchSize = isset($options['batch_size']) ? (int) $options['batch_size'] : 25;
            $leaseDuration = isset($options['lease_duration']) ? (int) $options['lease_duration'] : 300;
            $this->runScheduledWorker($batchSize, $leaseDuration, $options);
        });
    }

    /**
     * Schedule the bounded outbox background worker with duplicate-schedule prevention.
     *
     * @param string $recurrence
     * @return bool
     */
    public function scheduleWorker(string $recurrence = self::CRON_INTERVAL): bool {
        if (wp_next_scheduled(self::CRON_HOOK)) {
            return true; // Duplicate-schedule prevention
        }
        $scheduled = wp_schedule_event(time(), $recurrence, self::CRON_HOOK);
        return $scheduled !== false;
    }

    /**
     * Clear and unschedule the outbox background worker hook (lifecycle cleanup).
     *
     * @return bool
     */
    public function clearSchedule(): bool {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        while ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
            $timestamp = wp_next_scheduled(self::CRON_HOOK);
        }
        wp_clear_scheduled_hook(self::CRON_HOOK);
        return wp_next_scheduled(self::CRON_HOOK) === false;
    }

    /**
     * Check if the worker is currently scheduled in WordPress cron.
     *
     * @return bool
     */
    public function isScheduled(): bool {
        return wp_next_scheduled(self::CRON_HOOK) !== false;
    }

    /**
     * Get active table name.
     */
    public function getTableName(): string {
        return $this->tableName;
    }

    /**
     * Set table name (used for isolated testing).
     */
    public function setTableName(string $tableName): void {
        $this->tableName = $tableName;
    }

    /**
     * Compute a deterministic SHA-256 hash of a completion payload.
     * Sorts keys recursively so whitespace/key-ordering does not alter the hash.
     *
     * @param array $payload
     * @return string
     */
    public function computePayloadHash(array $payload): string {
        $actionData = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
        $normalized = $this->normalizeArrayRecursive($actionData);
        return hash('sha256', (string) json_encode($normalized));
    }

    /**
     * Recursively sort array keys to produce canonical JSON serialization.
     */
    protected function normalizeArrayRecursive(array $data): array {
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->normalizeArrayRecursive($v);
            }
        }
        return $data;
    }

    /**
     * Validate an action identity against existing records.
     * Ensures strict scoping to student, tool, and action, rejecting conflicting reuse.
     *
     * @param string $actionId
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param array  $payload
     * @return array|null Returns existing event data if identical replay, null if fresh, throws on conflict.
     * @throws ActionConflictException
     */
    public function checkActionIdentity(string $actionId, int $studentId, string $toolType, string $toolKey, array $payload): ?array {
        if (empty($actionId)) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, event_uuid, action_id, student_id, tool_type, tool_key, event_type, payload, payload_hash, status, attempts, last_error, created_at
             FROM {$this->tableName}
             WHERE action_id = %s
             LIMIT 1",
            $actionId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $existingStudentId = (int) $row['student_id'];
        $existingToolType = (string) $row['tool_type'];
        $existingToolKey = (string) $row['tool_key'];
        $existingPayloadHash = (string) $row['payload_hash'];

        // 1. Cross-student identity reuse check
        if ($existingStudentId !== $studentId) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different students.",
                $actionId,
                [
                    'conflict_type' => 'student_mismatch',
                    'requested_student' => $studentId,
                    'existing_student' => $existingStudentId
                ],
                409
            );
        }

        // 2. Cross-tool or cross-tool-key identity reuse check
        if ($existingToolType !== $toolType || $existingToolKey !== $toolKey) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different tools or tool keys.",
                $actionId,
                [
                    'conflict_type' => 'tool_mismatch',
                    'requested_tool' => "{$toolType}:{$toolKey}",
                    'existing_tool' => "{$existingToolType}:{$existingToolKey}"
                ],
                409
            );
        }

        // 3. Conflicting payload check
        $currentHash = $this->computePayloadHash($payload);
        if ($existingPayloadHash !== $currentHash) {
            throw new ActionConflictException(
                "Conflicting payload for previously completed action identity '{$actionId}'.",
                $actionId,
                [
                    'conflict_type' => 'payload_mismatch',
                    'requested_hash' => $currentHash,
                    'existing_hash' => $existingPayloadHash
                ],
                409
            );
        }

        // Identical match -> idempotent replay
        $row['is_duplicate'] = true;
        return $row;
    }

    /**
     * Atomically enqueue a durable outbox event inside the caller's active database transaction.
     * Throws an exception on any failure so the caller rolls back authoritative changes.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @param string $actionId
     * @param string $eventType
     * @param array  $payload
     * @param array  $options
     * @return array
     * @throws Exception
     */
    public function enqueue(int $studentId, string $toolType, string $toolKey, string $actionId, string $eventType, array $payload, array $options = []): array {
        if ($studentId <= 0 || empty($toolType) || empty($actionId) || empty($eventType)) {
            throw new Exception("Invalid parameters for outbox enqueue.");
        }

        // Check for conflicting reuse or identical replay
        $existing = $this->checkActionIdentity($actionId, $studentId, $toolType, $toolKey, $payload);
        if ($existing !== null) {
            return $existing;
        }

        $now = current_time('mysql');
        $eventUuid = wp_generate_uuid4();
        $payloadHash = $this->computePayloadHash($payload);
        $payloadJson = json_encode($this->normalizeArrayRecursive($payload));
        $maxAttempts = isset($options['max_attempts']) ? max(1, (int) $options['max_attempts']) : 3;

        // Forced failure hook for testing transaction rollback atomicity
        if (isset($payload['test_force_outbox_failure']) && $payload['test_force_outbox_failure']) {
            throw new Exception("Simulated outbox event insertion failure.");
        }

        $inserted = $this->wpdb->insert($this->tableName, [
            'event_uuid'       => $eventUuid,
            'action_id'        => $actionId,
            'student_id'       => $studentId,
            'tool_type'        => $toolType,
            'tool_key'         => $toolKey ?: 'default',
            'event_type'       => $eventType,
            'payload'          => $payloadJson,
            'payload_hash'     => $payloadHash,
            'status'           => 'pending',
            'attempts'         => 0,
            'max_attempts'     => $maxAttempts,
            'claimed_by'       => null,
            'claimed_at'       => null,
            'lease_expires_at' => null,
            'scheduled_at'     => !empty($options['scheduled_at']) ? $options['scheduled_at'] : $now,
            'processed_at'     => null,
            'last_error'       => null,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);

        if ($inserted === false || !empty($this->wpdb->last_error)) {
            throw new Exception("Failed to enqueue outbox event: " . ($this->wpdb->last_error ?: 'Unknown database error'));
        }

        $outboxId = (int) $this->wpdb->insert_id;

        return [
            'id'           => $outboxId,
            'event_uuid'   => $eventUuid,
            'action_id'    => $actionId,
            'student_id'   => $studentId,
            'tool_type'    => $toolType,
            'tool_key'     => $toolKey,
            'event_type'   => $eventType,
            'status'       => 'pending',
            'is_duplicate' => false,
        ];
    }

    /**
     * Atomically claim a bounded batch of jobs eligible for execution or lease recovery.
     * Prevents concurrent workers from claiming the same jobs using atomic locking.
     * Enforces crash recovery attempt limits, assigns a unique claim token per job,
     * and supports optional fixture scoping filters for test isolation.
     *
     * @param int         $limit
     * @param int         $leaseDurationSeconds
     * @param string|null $workerId
     * @param array       $options Optional scoping filters (e.g. ['student_id' => 123, 'job_ids' => [1, 2]])
     * @return array<object> Claimed job records.
     * @throws Exception
     */
    public function claimBatch(int $limit = 10, int $leaseDurationSeconds = 300, ?string $workerId = null, array $options = []): array {
        $workerId = $workerId ?: (getmypid() . '_' . wp_generate_uuid4());
        $now = current_time('mysql');
        $leaseExpiresAt = date('Y-m-d H:i:s', current_time('timestamp') + $leaseDurationSeconds);
        $limit = max(1, $limit);

        // Optional scoping filters for test isolation
        $extraWhere = "";
        if (!empty($options['student_id'])) {
            $extraWhere .= $this->wpdb->prepare(" AND student_id = %d", (int) $options['student_id']);
        }
        if (!empty($options['job_ids']) && is_array($options['job_ids'])) {
            $sanitizedIds = implode(',', array_map('intval', $options['job_ids']));
            if (!empty($sanitizedIds)) {
                $extraWhere .= " AND id IN ({$sanitizedIds})";
            }
        }

        // Start transaction for atomic claim
        $resStart = $this->wpdb->query('START TRANSACTION');
        if ($resStart === false || !empty($this->wpdb->last_error)) {
            throw new Exception("Failed to start transaction for outbox claim: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        try {
            // Sweep expired crashed jobs that exceeded max_attempts to terminal failed status
            $this->wpdb->query($this->wpdb->prepare(
                "UPDATE {$this->tableName}
                 SET status = 'failed',
                     last_error = 'Worker lease expired; max attempts exceeded (crash recovery)',
                     lease_expires_at = NULL,
                     processed_at = %s,
                     updated_at = %s
                 WHERE status = 'claimed' AND lease_expires_at < %s AND attempts >= max_attempts {$extraWhere}",
                $now, $now, $now
            ));

            // Find eligible jobs:
            // 1. Pending or retryable jobs whose scheduled_at has arrived (or explicit job_ids targeted) and attempts < max_attempts
            // 2. Claimed jobs whose lease has expired (worker crash recovery!) and attempts < max_attempts
            $ignoreSchedule = !empty($options['job_ids']) || !empty($options['ignore_schedule']);
            $scheduleClause = $ignoreSchedule ? "1=1" : $this->wpdb->prepare("scheduled_at <= %s", $now);

            $sql = $this->wpdb->prepare(
                "SELECT id, event_uuid, action_id, student_id, tool_type, tool_key, event_type, payload, status, attempts, max_attempts, consumer_receipts
                 FROM {$this->tableName}
                 WHERE ((status IN ('pending', 'retryable') AND {$scheduleClause} AND attempts < max_attempts)
                    OR (status = 'claimed' AND lease_expires_at < %s AND attempts < max_attempts)) {$extraWhere}
                 ORDER BY scheduled_at ASC, id ASC
                 LIMIT %d
                 FOR UPDATE",
                $now,
                $limit
            );

            $rows = $this->wpdb->get_results($sql);
            if (empty($rows)) {
                $this->wpdb->query('COMMIT');
                return [];
            }

            // Assign unique claim token to each claimed job and increment attempts
            foreach ($rows as $row) {
                $claimToken = wp_generate_uuid4();
                $updateSql = $this->wpdb->prepare(
                    "UPDATE {$this->tableName}
                     SET status = 'claimed',
                         claimed_by = %s,
                         claim_token = %s,
                         claimed_at = %s,
                         lease_expires_at = %s,
                         attempts = attempts + 1,
                         updated_at = %s
                     WHERE id = %d",
                    $workerId,
                    $claimToken,
                    $now,
                    $leaseExpiresAt,
                    $now,
                    $row->id
                );

                $resUpdate = $this->wpdb->query($updateSql);
                if ($resUpdate === false || !empty($this->wpdb->last_error)) {
                    throw new Exception("Failed to update claimed job {$row->id}: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }

                $row->attempts = (int) $row->attempts + 1;
                $row->status = 'claimed';
                $row->claimed_by = $workerId;
                $row->claim_token = $claimToken;
                $row->claimed_at = $now;
                $row->lease_expires_at = $leaseExpiresAt;
            }

            $resCommit = $this->wpdb->query('COMMIT');
            if ($resCommit === false || !empty($this->wpdb->last_error)) {
                throw new Exception("Failed to commit job claim transaction: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
            }

            return $rows;
        } catch (Throwable $e) {
            $this->wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Renew an active worker lease. Strictly requires current claim token and checks affected rows.
     *
     * @param int    $jobId
     * @param string $claimToken
     * @param int    $additionalSeconds
     * @return bool
     */
    public function renewLease(int $jobId, string $claimToken, int $additionalSeconds = 300): bool {
        if ($jobId <= 0 || empty($claimToken)) {
            return false;
        }
        $now = current_time('mysql');
        $newExpires = date('Y-m-d H:i:s', current_time('timestamp') + $additionalSeconds);
        $res = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->tableName}
             SET lease_expires_at = %s, updated_at = %s
             WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s)",
            $newExpires, $now, $jobId, $claimToken, $now
        ));
        return ($res !== false && $res > 0 && empty($this->wpdb->last_error));
    }

    /**
     * Atomically record an effect receipt for a specific consumer.
     * Enforces live claim ownership with claimToken and verifies write results.
     *
     * @param int    $jobId
     * @param string $claimToken
     * @param string $consumerName
     * @return bool
     */
    public function recordConsumerReceipt(int $jobId, string $claimToken, string $consumerName): bool {
        if ($jobId <= 0 || empty($claimToken) || empty($consumerName)) {
            return false;
        }

        $now = current_time('mysql');
        $raw = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT consumer_receipts FROM {$this->tableName} WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s) LIMIT 1",
            $jobId,
            $claimToken,
            $now
        ));

        if ($raw === null && empty($this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$this->tableName} WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s) LIMIT 1",
            $jobId,
            $claimToken,
            $now
        )))) {
            return false; // Not found, expired lease, or unowned claim token
        }

        $receipts = !empty($raw) ? (json_decode((string) $raw, true) ?: []) : [];
        if (!in_array($consumerName, $receipts, true)) {
            $receipts[] = $consumerName;
        }
        $json = json_encode(array_values(array_unique($receipts)));

        $res = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->tableName} SET consumer_receipts = %s, updated_at = %s WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s)",
            $json,
            $now,
            $jobId,
            $claimToken,
            $now
        ));

        return ($res !== false && empty($this->wpdb->last_error));
    }

    /**
     * Check if a specific consumer has already recorded an effect receipt.
     *
     * @param int    $jobId
     * @param string $consumerName
     * @return bool
     */
    public function hasConsumerReceipt(int $jobId, string $consumerName): bool {
        $raw = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT consumer_receipts FROM {$this->tableName} WHERE id = %d LIMIT 1",
            $jobId
        ));
        if (empty($raw)) {
            return false;
        }
        $receipts = json_decode((string) $raw, true) ?: [];
        return in_array($consumerName, $receipts, true);
    }

    /**
     * Bounded worker entrypoint for cron or CLI execution.
     *
     * @param int   $batchSize
     * @param int   $leaseDuration
     * @param array $options Optional scoping filters
     * @return array
     */
    public function runScheduledWorker(int $batchSize = 25, int $leaseDuration = 300, array $options = []): array {
        return $this->processBatch($batchSize, $leaseDuration, null, $options);
    }

    /**
     * Process a bounded batch of outbox jobs.
     *
     * @param int           $batchSize
     * @param int           $leaseDurationSeconds
     * @param callable|null $customProcessor Optional processor callback for test fixtures.
     * @param array         $options Scoping options forwarded to claimBatch.
     * @return array
     */
    public function processBatch(int $batchSize = 10, int $leaseDurationSeconds = 300, ?callable $customProcessor = null, array $options = []): array {
        $jobs = $this->claimBatch($batchSize, $leaseDurationSeconds, null, $options);
        $succeeded = 0;
        $failed = 0;
        $retried = 0;
        $processedJobs = [];

        foreach ($jobs as $job) {
            $token = $job->claim_token ?? null;
            try {
                if ($customProcessor !== null) {
                    $customProcessor($job);
                } else {
                    $this->processJob($job, $token);
                }
                $marked = $this->markJobCompleted((int) $job->id, $token);
                if ($marked) {
                    $this->notifyJobOutcome($job, 'completed', null);
                    $succeeded++;
                    $processedJobs[] = ['id' => (int) $job->id, 'status' => 'completed'];
                } else {
                    $failed++;
                    $processedJobs[] = ['id' => (int) $job->id, 'status' => 'stale_claim_rejected', 'error' => 'Claim token expired or overwritten'];
                }
            } catch (Throwable $e) {
                $result = $this->handleJobFailure($job, $e, $token);
                $this->notifyJobOutcome($job, $result['status'], $e->getMessage());
                if ($result['status'] === 'failed') {
                    $failed++;
                } else {
                    $retried++;
                }
                $processedJobs[] = ['id' => (int) $job->id, 'status' => $result['status'], 'error' => $e->getMessage()];
            }
        }

        return [
            'claimed'   => count($jobs),
            'succeeded' => $succeeded,
            'failed'    => $failed,
            'retried'   => $retried,
            'jobs'      => $processedJobs,
        ];
    }

    /**
     * Execute consumers for a single outbox job with idempotent delivery.
     * Uses atomic effect receipts to ensure crash-after-effect-before-acknowledgment safety.
     * Rejects stale workers before effects are executed.
     *
     * @param object      $job
     * @param string|null $claimToken
     * @throws Exception
     */
    /**
     * Trigger testing crash point for process-termination fault injection tests.
     */
    public function triggerTestCrashPoint(string $point, int $jobId, ?string $consumerName = null, ?object $job = null): void {
        $payload = ($job && isset($job->payload)) ? (json_decode((string) $job->payload, true) ?: []) : [];
        $targetPoint = $payload['test_crash_point'] ?? (getenv('CNM_OUTBOX_CRASH_AT') ?: null);
        if (empty($targetPoint)) {
            return;
        }

        $targetConsumer = $payload['test_crash_consumer'] ?? (getenv('CNM_OUTBOX_CRASH_CONSUMER') ?: null);
        if (!empty($targetConsumer) && !empty($consumerName) && $consumerName !== $targetConsumer) {
            return;
        }

        $isCrash1 = ($targetPoint === 'after_consumer_effect_before_receipt' || $targetPoint === 'before_receipt') && $point === 'after_consumer_effect_before_receipt';
        $isCrash2 = ($targetPoint === 'after_receipt_commit_before_ack' || $targetPoint === 'before_ack') && $point === 'after_receipt_commit_before_ack';
        $isCrash3 = ($targetPoint === 'after_recalculate_before_snapshot' || $targetPoint === 'after_consumer_commit') && $point === 'after_consumer_commit' && $consumerName === 'recalculateReadiness';

        if ($isCrash1) {
            exit(42);
        }
        if ($isCrash2) {
            exit(43);
        }
        if ($isCrash3) {
            exit(44);
        }
    }

    public function processJob(object $job, ?string $claimToken = null): void {
        $jobId = (int) ($job->id ?? 0);
        $token = $claimToken ?: ($job->claim_token ?? null);

        if (empty($token)) {
            throw new Exception("processJob requires a valid claim token for job {$jobId}.");
        }

        $now = current_time('mysql');

        // Live ownership check BEFORE executing ANY consumer effects:
        // Stale workers or expired leases are rejected here before making partial writes!
        if ($jobId > 0) {
            $ownerRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT status, claim_token, lease_expires_at FROM {$this->tableName} WHERE id = %d LIMIT 1",
                $jobId
            ));

            if (!$ownerRow) {
                throw new Exception("Outbox job {$jobId} not found in database.");
            }

            if ($ownerRow->status === 'completed') {
                return; // Idempotent no-op
            }

            if ($ownerRow->status !== 'claimed' || $ownerRow->claim_token !== $token) {
                throw new Exception("Cannot process outbox job {$jobId}: stale worker or invalid claim token.");
            }

            if (!empty($ownerRow->lease_expires_at) && $ownerRow->lease_expires_at < $now) {
                throw new Exception("Cannot process outbox job {$jobId}: claim lease expired at {$ownerRow->lease_expires_at}.");
            }
        } elseif (isset($job->status) && $job->status === 'completed') {
            return;
        }

        $studentId = (int) $job->student_id;
        $toolType = (string) $job->tool_type;
        $payload = json_decode((string) $job->payload, true) ?: [];

        // Check for simulated failure hook in testing
        if (!empty($payload['test_force_processing_failure'])) {
            throw new Exception("Simulated recalculation processing failure.");
        }

        $isAutosave = ($job && (($job->event_type ?? '') === 'tool_autosaved' || ($job->event_name ?? '') === 'tool_autosaved'));
        $isTestAttempt = ($job && (($job->event_type ?? '') === 'test_attempt_submitted' || ($job->event_name ?? '') === 'test_attempt_submitted'));
        $isLectureCompleted = ($job && (($job->event_type ?? '') === 'lecture_completed' || ($job->event_name ?? '') === 'lecture_completed'));
        $isCheckpointCompleted = ($job && (($job->event_type ?? '') === 'checkpoint_completed' || ($job->event_name ?? '') === 'checkpoint_completed'));
        $isAdmissionCompleted = ($job && (($job->event_type ?? '') === 'admission_completed' || ($job->event_name ?? '') === 'admission_completed'));
        $isFreeTrialStarted = ($job && strtolower($toolType) === 'commerce' && (($job->event_type ?? '') === 'free_trial_started' || ($job->event_name ?? '') === 'free_trial_started'));
        $isDoubtLifecycle = ($job && in_array($job->event_type ?? '', ['doubt_submitted', 'doubt_answered', 'doubt_resolved', 'doubt_reopened'], true));
        $isOnboardingJourney = ($job && in_array($job->event_type ?? '', ['onboarding_completed', 'diagnostic_completed', 'mentor_assigned', 'first_mission_completed'], true));
        $isLiveSessionLifecycle = ($job && in_array($job->event_type ?? '', [
            'live_session_registered',
            'live_session_reminder',
            'live_session_rescheduled',
            'live_session_cancelled'
        ], true));

        if ($isTestAttempt) {
            // Test attempt submitted: atomic consumers for XP, analysis, domain events, readiness, AI context, and snapshot
            $consumers = [
                'awardXP'                 => function() use ($studentId, $payload) {
                    $scoreId = (int) ($payload['score_id'] ?? 0);
                    $this->awardTestXP($studentId, $scoreId);
                },
                'analysis'                => function() use ($studentId, $payload) {
                    if (!empty($payload['test_inject_during_downstream'])) {
                        throw new Exception("Simulated crash during downstream processing.");
                    }
                    $scoreId = (int) ($payload['score_id'] ?? 0);
                    $incorrectSubTopics = (array) ($payload['incorrect_sub_topics'] ?? []);
                    $this->processTestAnalysis($scoreId, $studentId, $incorrectSubTopics);
                },
                'dispatchDomainEvent'     => function() use ($studentId, $payload) {
                    $scoreId = (int) ($payload['score_id'] ?? 0);
                    $this->dispatchTestDomainEvent($studentId, $scoreId, $payload);
                },
                'recalculateReadiness'    => function() use ($studentId) {
                    $this->recalculateReadiness($studentId);
                },
                'syncAIContextStore'      => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'updateDashboardSnapshot' => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } elseif ($isLectureCompleted) {
            // Lecture completion: update AI context, dispatch to Journey ledger, stage WhatsApp contract, and update dashboard snapshot.
            // Explicitly excludes XP awarding and readiness recalculation (no invented policies).
            $consumers = [
                'syncAIContextStore'          => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'dispatchJourney'             => function() use ($studentId, $payload, $job) {
                    $this->dispatchJourney($studentId, 'course_lecture', $payload, $job);
                },
                'stageWhatsAppNotification'   => function() use ($studentId, $payload) {
                    $this->stageWhatsAppNotificationContract($studentId, $payload);
                },
                'updateDashboardSnapshot'      => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } elseif ($isCheckpointCompleted) {
            // Checkpoint completion: update AI context, dispatch to Journey ledger, and update dashboard snapshot.
            // Explicitly excludes XP awarding, readiness recalculation, predicted rank changes, and WhatsApp dispatch per Phase C specification.
            $consumers = [
                'syncAIContextStore'      => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'dispatchJourney'         => function() use ($studentId, $payload, $job) {
                    $this->dispatchJourney($studentId, 'checkpoint', $payload, $job);
                },
                'updateDashboardSnapshot' => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
                'syncOnboardingDiagnostic' => function() use ($studentId) {
                    $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
                    $checklist = $journeyService->getStudentChecklist($studentId);
                    if (!empty($checklist['milestones']['diagnostic_completed']['completed'])) {
                        $journeyService->syncStaffTasks($studentId);
                        $container = \CNM\Dashboard\App\Container::getInstance();
                        $waService = null;
                        if ($container->has(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class)) {
                            $waService = $container->make(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
                        } else {
                            $waService = new \CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService();
                        }
                        $diagScore = $checklist['milestones']['diagnostic_completed']['evidence']['score_percentage'] ?? 0;
                        $waService->stageNotificationContract('diagnostic_completed', $studentId, [
                            'score_percentage' => $diagScore,
                        ]);
                    }
                },
            ];
        } elseif ($isAdmissionCompleted) {
            // Admission completion: seed onboarding journey, stage admission notification, dispatch Journey ledger, and update dashboard snapshot.
            // Explicitly isolates post-processing and never marks student onboarding completed prematurely.
            $consumers = [
                'seedOnboardingJourney'      => function() use ($studentId) {
                    $container = \CNM\Dashboard\App\Container::getInstance();
                    if ($container->has(\CNM\Dashboard\Services\OnboardingJourneySeeder::class)) {
                        $seeder = $container->make(\CNM\Dashboard\Services\OnboardingJourneySeeder::class);
                        $seeder->seedIfNewStudent($studentId);
                    }
                },
                'stageAdmissionNotification' => function() use ($studentId, $payload) {
                    $container = \CNM\Dashboard\App\Container::getInstance();
                    $waService = null;
                    if ($container->has(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class)) {
                        $waService = $container->make(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
                    } elseif ($container->has(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class)) {
                        $waService = $container->make(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class);
                    }
                    if (!$waService) {
                        throw new RuntimeException("Missing required notification service dependency for admission notification.");
                    }
                    $contract = $waService->stageNotificationContract('admission_confirmed', $studentId, [
                        'order_number' => $payload['order_number'] ?? '',
                        'product_code' => strtoupper($payload['product_code'] ?? ''),
                        'amount'       => (int) ($payload['amount'] ?? 0),
                    ]);
                    if (empty($contract)) {
                        throw new RuntimeException("Failed to persist staged WhatsApp admission notification.");
                    }
                },
                'syncCrmIdentity'            => function() use ($studentId, $payload, $job) {
                    $this->syncCrmIdentityOnAdmission($studentId, $payload, $job);
                },
                'dispatchJourney'            => function() use ($studentId, $payload, $job) {
                    $this->dispatchJourney($studentId, 'admission', $payload, $job);
                },
                'updateDashboardSnapshot'     => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
                'syncStaffTasks'              => function() use ($studentId) {
                    $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
                    $journeyService->syncStaffTasks($studentId);
                },
            ];
        } elseif ($isOnboardingJourney) {
            $eventType = $job->event_type ?? '';
            $consumers = [
                'syncStaffTasks'              => function() use ($studentId) {
                    $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
                    $journeyService->syncStaffTasks($studentId);
                },
                'stageWhatsAppNotification'   => function() use ($studentId, $eventType, $payload) {
                    $container = \CNM\Dashboard\App\Container::getInstance();
                    $waService = null;
                    if ($container->has(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class)) {
                        $waService = $container->make(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
                    } elseif ($container->has(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class)) {
                        $waService = $container->make(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class);
                    } else {
                        $waService = new \CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService();
                    }
                    $cleanPayload = (array)$payload;
                    unset($cleanPayload['notes'], $cleanPayload['internal_notes']);
                    $waService->stageNotificationContract($eventType, $studentId, $cleanPayload);
                },
                'updateDashboardSnapshot'     => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } elseif ($isLiveSessionLifecycle) {
            // Live session lifecycle: stage WhatsApp notification contract, update dashboard snapshot.
            // Explicitly excludes XP awarding, readiness recalculation, predicted rank changes (no inferred attendance or mastery).
            $eventType = $job->event_type ?? '';
            $consumers = [
                'stageWhatsAppNotification'   => function() use ($studentId, $eventType, $payload, $job) {
                    $sessionId = (int)($payload['session_id'] ?? 0);
                    if ($sessionId > 0) {
                        global $wpdb;
                        $tSessions = $wpdb->prefix . 'cnm_live_sessions';
                        $tRegistrations = $wpdb->prefix . 'cnm_live_session_registrations';
                        $lockKey = "cnm_live_session_{$sessionId}";

                        // Require GET_LOCK success; timeout/failure must throw and leave the job retryable without a success receipt
                        $timeout = isset($payload['test_lock_timeout']) ? (int)$payload['test_lock_timeout'] : 15;
                        $lockAcquired = (int)$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockKey, $timeout));
                        if ($lockAcquired !== 1) {
                            throw new \RuntimeException("Could not acquire lock for live session #{$sessionId}: concurrency timeout.");
                        }

                        // Register lock release on consumer transaction commit or rollback:
                        // Guarantees lock is held through validation, staging, and through transaction commit/rollback
                        $this->registerConsumerPostCommitCallback(function() use ($wpdb, $lockKey) {
                            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
                        });
                        $this->registerConsumerPostRollbackCallback(function() use ($wpdb, $lockKey) {
                            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
                        });

                        // Fresh authoritative read under shared session lock
                        $session = $wpdb->get_row($wpdb->prepare(
                            "SELECT * FROM {$tSessions} WHERE id = %d LIMIT 1",
                            $sessionId
                        ), ARRAY_A);

                        // If session does not exist, suppress
                        if (!$session) {
                            return;
                        }

                        if ($eventType === 'live_session_reminder') {
                            // Check student notification preference
                            if (!$this->isStudentNotificationEnabled($studentId, 'email_live_reminders')) {
                                return;
                            }

                            // If session was cancelled, suppress reminder delivery
                            if (($session['status'] ?? '') === 'cancelled') {
                                return;
                            }

                            // Check session revision: suppress obsolete reminders from earlier revisions
                            $jobRev = (int)($payload['session_revision'] ?? 0);
                            $currRev = (int)($session['revision'] ?? 1);
                            if ($jobRev > 0 && $jobRev !== $currRev) {
                                return;
                            }

                            // Check if session start time was changed (rescheduled)
                            $currentStartUtc = gmdate('Y-m-d H:i:s', strtotime($session['start_time']));
                            $payloadStartUtc = !empty($payload['start_time_utc'])
                                ? gmdate('Y-m-d H:i:s', strtotime($payload['start_time_utc']))
                                : (!empty($payload['start_time']) ? gmdate('Y-m-d H:i:s', strtotime($payload['start_time'])) : null);

                            if ($payloadStartUtc !== null && $payloadStartUtc !== $currentStartUtc) {
                                // Obsolete / stale reminder due to rescheduling: suppress!
                                return;
                            }

                            // Recheck registration status
                            $reg = $wpdb->get_row($wpdb->prepare(
                                "SELECT * FROM {$tRegistrations} WHERE session_id = %d AND student_id = %d LIMIT 1",
                                $sessionId,
                                $studentId
                            ), ARRAY_A);

                            if (!$reg || ($reg['status'] ?? '') !== 'registered') {
                                // Student no longer registered: suppress!
                                return;
                            }

                            // Check registration generation: suppress obsolete reminders from earlier generations
                            $jobGen = (int)($payload['registration_generation'] ?? 0);
                            $currGen = (int)($reg['generation'] ?? 1);
                            if ($jobGen > 0 && $jobGen !== $currGen) {
                                return;
                            }

                            // Recheck audience / program entitlement
                            $liveSessionService = new \CNM\Dashboard\Services\LiveSession\LiveSessionService();
                            if (!$liveSessionService->isStudentEntitled($studentId, $session)) {
                                // Student no longer entitled: suppress!
                                return;
                            }
                        }

                        // Deterministic test hook: pause worker after validation while holding lock
                        if (!empty($payload['test_pause_file'])) {
                            $readySignal = (string)$payload['test_pause_file'] . '.ready';
                            file_put_contents($readySignal, 'ready');
                            $releaseSignal = (string)$payload['test_pause_file'] . '.proceed';
                            $maxWait = isset($payload['test_pause_timeout']) ? (int)$payload['test_pause_timeout'] : 5;
                            $startWait = microtime(true);
                            while (!file_exists($releaseSignal) && (microtime(true) - $startWait) < $maxWait) {
                                usleep(20000); // 20ms
                            }
                        }
                    }

                    // Staging durable notification: DO NOT release lock between validation and staging!
                    $container = \CNM\Dashboard\App\Container::getInstance();
                    $waService = null;
                    if ($container->has(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class)) {
                        $waService = $container->make(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
                    } elseif ($container->has(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class)) {
                        $waService = $container->make(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class);
                    } else {
                        $waService = new \CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService();
                    }
                    $cleanPayload = (array)$payload;
                    unset($cleanPayload['notes'], $cleanPayload['internal_notes']);
                    $waService->stageNotificationContract($eventType, $studentId, $cleanPayload);
                },
                'updateDashboardSnapshot'     => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } elseif ($isDoubtLifecycle) {
            // Doubt lifecycle: sync AI context, dispatch to Journey ledger, stage notification, update dashboard snapshot.
            // Explicitly excludes XP awarding, readiness recalculation, predicted rank changes (no fabricated mastery).
            $consumers = [
                'syncAIContextStore'          => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'dispatchJourney'             => function() use ($studentId, $payload, $job) {
                    $this->dispatchDoubtJourney($studentId, $payload, $job);
                },
                'stageWhatsAppNotification'   => function() use ($studentId, $payload, $job) {
                    $this->stageDoubtWhatsAppNotificationContract($studentId, $payload, $job);
                },
                'updateDashboardSnapshot'     => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } elseif ($isFreeTrialStarted) {
            // 7-day free trial activation: acknowledge and log trial start cleanly without
            // falling into the default completion branch (which would erroneously emit ADMISSION_COMPLETED).
            $consumers = [
                'logFreeTrialStarted' => function() use ($studentId, $payload) {
                    $expiresAt = (string) ($payload['expires_at'] ?? '');
                    error_log(sprintf(
                        'CNM OutboxWorker: Processed commerce/free_trial_started for student %d (expires_at=%s)',
                        $studentId,
                        $expiresAt !== '' ? $expiresAt : 'unknown'
                    ));
                },
            ];
        } elseif ($isAutosave) {
            // Autosave jobs: omit achievement Journey consumer, retain durable read-model refresh work
            $consumers = [
                'syncAIContextStore'      => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'updateDashboardSnapshot' => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        } else {
            // Completion jobs: calculate readiness and dependent rank values BEFORE refreshing dashboard snapshot
            $consumers = [
                'syncAIContextStore'      => function() use ($studentId) {
                    $this->syncAIContextStore($studentId);
                },
                'recalculateReadiness'    => function() use ($studentId) {
                    $this->recalculateReadiness($studentId);
                },
                'dispatchJourney'         => function() use ($studentId, $toolType, $payload, $job) {
                    $this->dispatchJourney($studentId, $toolType, $payload, $job);
                },
                'updateDashboardSnapshot' => function() use ($studentId) {
                    $this->updateDashboardSnapshot($studentId);
                },
            ];
        }

        foreach ($consumers as $consumerName => $callable) {
            if ($jobId > 0 && $this->hasConsumerReceipt($jobId, $consumerName)) {
                continue; // Already executed and durably acknowledged
            }

            if ($jobId > 0) {
                $resStart = $this->wpdb->query('START TRANSACTION');
                if ($resStart === false || !empty($this->wpdb->last_error)) {
                    throw new Exception("START TRANSACTION failed for consumer {$consumerName}: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }
                try {
                    // Recheck unexpired claim ownership AND receipts under the transaction lock (FOR UPDATE)
                    $ownerRow = $this->wpdb->get_row($this->wpdb->prepare(
                        "SELECT id, consumer_receipts, lease_expires_at FROM {$this->tableName} WHERE id = %d AND claim_token = %s AND status = 'claimed' FOR UPDATE",
                        $jobId,
                        $token
                    ));

                    if (!$ownerRow) {
                        throw new Exception("Lost claim ownership before executing consumer {$consumerName} for job {$jobId}.");
                    }

                    if (!empty($ownerRow->lease_expires_at) && $ownerRow->lease_expires_at < current_time('mysql')) {
                        throw new Exception("Claim lease expired before executing consumer {$consumerName} for job {$jobId}.");
                    }

                    // Recheck receipts under transaction lock
                    $lockedReceipts = !empty($ownerRow->consumer_receipts) ? (json_decode((string) $ownerRow->consumer_receipts, true) ?: []) : [];
                    if (in_array($consumerName, $lockedReceipts, true)) {
                        $this->wpdb->query('COMMIT');
                        continue;
                    }

                    // Execute real consumer effect
                    $callable();

                    // === FAULT INJECTION POINT 1: After real consumer writes, BEFORE receipt ===
                    $this->triggerTestCrashPoint('after_consumer_effect_before_receipt', $jobId, $consumerName, $job);

                    // Atomically record receipt within the same transaction
                    $receiptOk = $this->recordConsumerReceipt($jobId, $token, $consumerName);
                    if (!$receiptOk) {
                        throw new Exception("Failed to record consumer receipt for {$consumerName} on job {$jobId}.");
                    }

                    $resCommit = $this->wpdb->query('COMMIT');
                    if ($resCommit === false || !empty($this->wpdb->last_error)) {
                        throw new Exception("Failed to commit consumer effect transaction for {$consumerName}: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                    }

                    foreach ($this->consumerPostCommitCallbacks as $cb) {
                        try { $cb(); } catch (\Throwable $ignore) {}
                    }
                } catch (Throwable $e) {
                    $this->wpdb->query('ROLLBACK');
                    foreach ($this->consumerPostRollbackCallbacks as $cb) {
                        try { $cb(); } catch (\Throwable $ignore) {}
                    }
                    throw $e;
                } finally {
                    $this->consumerPostCommitCallbacks = [];
                    $this->consumerPostRollbackCallbacks = [];
                }

                // === FAULT INJECTION POINT: After consumer commit (e.g. after recalculateReadiness before snapshot refresh) ===
                $this->triggerTestCrashPoint('after_consumer_commit', $jobId, $consumerName, $job);
            } else {
                $callable();
            }
        }

        // === FAULT INJECTION POINT 2: After receipt commit, BEFORE acknowledgment ===
        $this->triggerTestCrashPoint('after_receipt_commit_before_ack', $jobId, null, $job);
    }

    /**
     * Mark an outbox job as successfully completed.
     * Strictly requires current claim token and verifies affected rows.
     *
     * @param int         $jobId
     * @param string|null $claimToken
     * @return bool
     */
    public function markJobCompleted(int $jobId, ?string $claimToken = null): bool {
        if ($jobId <= 0 || empty($claimToken)) {
            return false;
        }
        $now = current_time('mysql');
        $res = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->tableName}
             SET status = 'completed',
                 processed_at = %s,
                 last_error = NULL,
                 lease_expires_at = NULL,
                 updated_at = %s
             WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s)",
            $now, $now, $jobId, $claimToken, $now
        ));
        return ($res !== false && $res > 0 && empty($this->wpdb->last_error));
    }

    /**
     * Handle job execution failure with exponential backoff or terminal failure transition.
     * Strictly requires current claim token and verifies live claim ownership.
     *
     * @param object|array $job
     * @param Throwable    $e
     * @param string|null  $claimToken
     * @return array
     */
    public function handleJobFailure($job, Throwable $e, ?string $claimToken = null): array {
        $jobId = (int) (is_object($job) ? ($job->id ?? 0) : ($job['id'] ?? 0));
        $attempts = (int) (is_object($job) ? ($job->attempts ?? 0) : ($job['attempts'] ?? 0));
        $maxAttempts = (int) (is_object($job) ? ($job->max_attempts ?? 3) : ($job['max_attempts'] ?? 3));
        $errorMsg = substr($e->getMessage(), 0, 1000);
        $now = current_time('mysql');
        $token = $claimToken ?: (is_object($job) ? ($job->claim_token ?? null) : ($job['claim_token'] ?? null));

        if ($jobId <= 0 || empty($token)) {
            return ['status' => 'rejected', 'attempts' => $attempts, 'error' => 'Invalid job reference or missing claim token'];
        }

        // Stale worker protection: verify job still owned with current unexpired claim token
        $isOwned = (bool) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$this->tableName} WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s) LIMIT 1",
            $jobId, $token, $now
        ));
        if (!$isOwned) {
            return [
                'status'   => 'rejected',
                'attempts' => $attempts,
                'error'    => 'Stale claim token: lease expired or reclaimed by another worker.'
            ];
        }

        if ($attempts >= $maxAttempts) {
            // Terminal failure reached: record inspectable error
            $updateSql = $this->wpdb->prepare(
                "UPDATE {$this->tableName}
                 SET status = 'failed',
                     last_error = %s,
                     lease_expires_at = NULL,
                     processed_at = %s,
                     updated_at = %s
                 WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s)",
                $errorMsg, $now, $now, $jobId, $token, $now
            );
            $res = $this->wpdb->query($updateSql);
            if ($res === false || $res === 0 || !empty($this->wpdb->last_error)) {
                return ['status' => 'rejected', 'attempts' => $attempts, 'error' => 'Failed to persist terminal failure transition: ' . ($this->wpdb->last_error ?: 'zero rows affected')];
            }

            error_log("[CNM Outbox] Terminal Job Failure: Job {$jobId} failed after {$attempts} attempts: {$errorMsg}");
            return ['status' => 'failed', 'attempts' => $attempts, 'error' => $errorMsg];
        }

        // Eligible for retry: calculate exponential backoff delay (e.g. 5s, 10s, 20s, ...)
        $delaySeconds = min(3600, 5 * (int) pow(2, max(0, $attempts - 1)));
        $nextScheduled = date('Y-m-d H:i:s', current_time('timestamp') + $delaySeconds);

        $updateSql = $this->wpdb->prepare(
            "UPDATE {$this->tableName}
             SET status = 'retryable',
                 scheduled_at = %s,
                 last_error = %s,
                 lease_expires_at = NULL,
                 updated_at = %s
             WHERE id = %d AND claim_token = %s AND status = 'claimed' AND (lease_expires_at IS NULL OR lease_expires_at >= %s)",
            $nextScheduled, $errorMsg, $now, $jobId, $token, $now
        );
        $res = $this->wpdb->query($updateSql);
        if ($res === false || $res === 0 || !empty($this->wpdb->last_error)) {
            return ['status' => 'rejected', 'attempts' => $attempts, 'error' => 'Failed to persist retryable transition: ' . ($this->wpdb->last_error ?: 'zero rows affected')];
        }

        return ['status' => 'retryable', 'attempts' => $attempts, 'next_scheduled_at' => $nextScheduled, 'error' => $errorMsg];
    }

    /**
     * Check if a student has any pending, claimed, or retryable recalculations.
     *
     * @param int         $studentId
     * @param string|null $toolType
     * @return bool
     */
    public function hasPendingRecalculation(int $studentId, ?string $toolType = null): bool {
        if ($studentId <= 0) {
            return false;
        }

        if ($toolType !== null && $toolType !== '') {
            $count = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableName}
                 WHERE student_id = %d AND tool_type = %s AND status IN ('pending', 'claimed', 'retryable')",
                $studentId,
                $toolType
            ));
        } else {
            $count = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableName}
                 WHERE student_id = %d AND status IN ('pending', 'claimed', 'retryable')",
                $studentId
            ));
        }

        return $count > 0;
    }

    /**
     * Retrieve the comprehensive recalculation status for a student or specific action identity.
     *
     * @param int         $studentId
     * @param string|null $actionId
     * @return array
     */
    public function getRecalculationStatus(int $studentId, ?string $actionId = null): array {
        if ($studentId <= 0) {
            return [
                'pending' => null,
                'status'  => 'unknown',
                'job_id'  => null,
                'error'   => null,
            ];
        }

        if ($actionId !== null && $actionId !== '') {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, status, last_error FROM {$this->tableName}
                 WHERE student_id = %d AND action_id = %s
                 ORDER BY id DESC LIMIT 1",
                $studentId,
                $actionId
            ));
        } else {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT id, status, last_error FROM {$this->tableName}
                 WHERE student_id = %d
                 ORDER BY id DESC LIMIT 1",
                $studentId
            ));
        }

        if (!$row) {
            return [
                'pending' => false,
                'status'  => 'not_scheduled',
                'job_id'  => null,
                'error'   => null,
            ];
        }

        $rawStatus = (string) $row->status;
        $isPending = in_array($rawStatus, ['pending', 'claimed', 'retryable'], true);

        return [
            'pending' => $isPending,
            'status'  => $isPending ? 'pending' : $rawStatus,
            'job_id'  => (int) $row->id,
            'error'   => $row->last_error ?: null,
        ];
    }

    /**
     * Compute subject metrics and sync trends to AI context store.
     * Fails on missing dependencies or database errors.
     *
     * @param int $studentId
     * @throws Exception
     */
    protected function syncAIContextStore(int $studentId): void {
        if (!class_exists(\CNM\Dashboard\Services\RuntimeEngine::class)) {
            throw new Exception("syncAIContextStore failed: RuntimeEngine class not found.");
        }
        $runtime = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class) : null;
        if (!$runtime) {
            throw new Exception("syncAIContextStore failed: RuntimeEngine could not be resolved from container.");
        }
        $runtime->syncAIContextStore($studentId);
        if (!empty($this->wpdb->last_error)) {
            throw new Exception("syncAIContextStore failed with database error: " . $this->wpdb->last_error);
        }
    }

    /**
     * Dispatch Journey events using the real JourneyEventDispatcher contract.
     * Persists authoritative normalized event in wp_cnm_learning_ledger.
     * Fails on missing dependencies or database errors.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param array  $payload
     * @throws Exception
     */
    protected function dispatchJourney(int $studentId, string $toolType, array $payload, ?object $job = null): void {
        $jobEventType = strtolower((string) ($job->event_type ?? ($job->event_name ?? '')));
        if (strtolower($toolType) === 'commerce' && $jobEventType === 'free_trial_started') {
            return; // Free trial start is not a paid admission; never dispatch ADMISSION_COMPLETED
        }

        if (!class_exists(\CNM\Dashboard\Journey\JourneyEventDispatcher::class)) {
            throw new Exception("dispatchJourney failed: JourneyEventDispatcher class not found.");
        }
        $dispatcher = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Journey\JourneyEventDispatcher::class) : null;
        if (!$dispatcher) {
            throw new Exception("dispatchJourney failed: JourneyEventDispatcher could not be resolved from container.");
        }

        $journeyTypeMap = [
            'course_lecture' => 'LECTURE_COMPLETED',
            'lecture'        => 'LECTURE_COMPLETED',
            'focus_session'  => 'FOCUS_SESSION_COMPLETED',
            'focus_block'    => 'FOCUS_SESSION_COMPLETED',
            'refocus'        => 'FOCUS_SESSION_COMPLETED',
            'mission_launch' => 'MISSION_COMPLETED',
            'daily_missions' => 'MISSION_COMPLETED',
            'power_planner'  => 'PLANNER_TASK_COMPLETED',
            'test_attempt'   => 'TEST_COMPLETED',
            'checkpoint'     => 'CHECKPOINT_COMPLETED',
            'admission'      => 'ADMISSION_COMPLETED',
            'commerce'       => 'ADMISSION_COMPLETED',
            'brain_dump'     => 'BRAIN_DUMP_WRITTEN',
            'rewire'         => 'REWIRE_SESSION_LOGGED',
            'rise_routine'   => 'RISE_ROUTINE_LOGGED',
            'streak'         => 'STREAK_INCREMENTED',
        ];

        $isAutosave = ($job && (($job->event_type ?? '') === 'tool_autosaved' || ($job->event_name ?? '') === 'tool_autosaved'));
        if ($isAutosave) {
            $autosaveJourneyMap = [
                'focus_session'  => 'MISSION_STARTED',
                'focus_block'    => 'MISSION_STARTED',
                'refocus'        => 'MISSION_STARTED',
                'mission_launch' => 'MISSION_STARTED',
                'daily_missions' => 'MISSION_STARTED',
                'power_planner'  => 'PLANNER_TASK_COMPLETED',
                'test_attempt'   => 'TEST_COMPLETED',
            'checkpoint'     => 'CHECKPOINT_COMPLETED',
            'admission'      => 'ADMISSION_COMPLETED',
            'commerce'       => 'ADMISSION_COMPLETED',
                'brain_dump'     => 'BRAIN_DUMP_WRITTEN',
                'rewire'         => 'REWIRE_SESSION_LOGGED',
                'rise_routine'   => 'RISE_ROUTINE_LOGGED',
                'streak'         => 'STREAK_INCREMENTED',
            ];
            $journeyType = $autosaveJourneyMap[strtolower($toolType)] ?? 'MISSION_STARTED';
            $originHook = "cnm_outbox_{$toolType}_autosaved";
        } else {
            $journeyType = $journeyTypeMap[strtolower($toolType)] ?? 'MISSION_COMPLETED';
            $originHook = "cnm_outbox_{$toolType}_completed";
        }

        // Pass durable event identity into the actual Journey data argument
        $eventIdentity = !empty($job->event_uuid) ? (string) $job->event_uuid : (!empty($payload['correlation_id']) ? (string) $payload['correlation_id'] : (string) ($job->action_id ?? ''));
        $data = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
        $data['correlation_id'] = $eventIdentity;
        $data['event_uuid'] = $eventIdentity;
        if (!empty($job->action_id)) {
            $data['action_id'] = $job->action_id;
        }

        $dispatcher->dispatchRaw($studentId, $data, $journeyType, $originHook);
        if (!empty($this->wpdb->last_error)) {
            throw new Exception("dispatchJourney failed with database error: " . $this->wpdb->last_error);
        }
    }

    /**
     * Recalculate and persist student readiness state and history.
     * Fails on missing dependencies, false results, or database errors.
     *
     * @param int $studentId
     * @throws Exception
     */
    protected function recalculateReadiness(int $studentId): void {
        if (!class_exists(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            throw new Exception("recalculateReadiness failed: ReadinessService class not found.");
        }
        $service = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class) : null;
        if (!$service) {
            throw new Exception("recalculateReadiness failed: ReadinessService could not be resolved from container.");
        }

        $dto = $service->recalculateReadiness($studentId);
        if (!$dto || !is_object($dto)) {
            throw new Exception("recalculateReadiness failed: ReadinessService returned false or invalid result for student {$studentId}.");
        }
        if (!empty($this->wpdb->last_error)) {
            throw new Exception("recalculateReadiness failed with database error: " . $this->wpdb->last_error);
        }
    }

    /**
     * Update unified dashboard snapshot.
     * Fails on missing dependencies, false results, or database errors.
     *
     * @param int $studentId
     * @throws Exception
     */
    protected function updateDashboardSnapshot(int $studentId): void {
        if (!class_exists(\CNM\Dashboard\Services\RuntimeEngine::class)) {
            throw new Exception("updateDashboardSnapshot failed: RuntimeEngine class not found.");
        }
        $runtime = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class) : null;
        if (!$runtime) {
            throw new Exception("updateDashboardSnapshot failed: RuntimeEngine could not be resolved from container.");
        }

        $res = $runtime->updateDashboardSnapshot($studentId);
        if ($res === false) {
            throw new Exception("updateDashboardSnapshot returned false for student {$studentId}.");
        }
        if (!empty($this->wpdb->last_error)) {
            throw new Exception("updateDashboardSnapshot failed with database error: " . $this->wpdb->last_error);
        }
    }

    /**
     * Award XP for test attempt submission consumer.
     * Requires XPService; throws RuntimeException if unavailable so consumer transaction rolls back.
     */
    /**
     * Prepare WhatsApp notification event contract for lecture completion.
     * Staged contract only - does NOT dispatch external network messages or WhatsApp calls.
     *
     * @param int   $studentId
     * @param array $payload
     * @return array Staged notification contract
     */
    public function stageWhatsAppNotificationContract(int $studentId, array $payload): array {
        if (function_exists('cnm_app')) {
            try {
                $notificationService = cnm_app(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
                if ($notificationService) {
                    return $notificationService->stageNotificationContract('lecture_completed', $studentId, [
                        'course_id'        => (int) ($payload['course_id'] ?? 0),
                        'course_title'     => (string) ($payload['course_title'] ?? 'Course'),
                        'lesson_id'        => (int) ($payload['lesson_id'] ?? 0),
                        'lesson_title'     => (string) ($payload['lesson_title'] ?? 'Lesson'),
                        'progress_percent' => (float) ($payload['progress_percent'] ?? 100.0),
                        'completed_at'     => (string) ($payload['completed_at'] ?? current_time('mysql')),
                    ]);
                }
            } catch (\Throwable $e) {
                // Fall back to direct metadata staging below if service resolution fails
            }
        }

        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : "Student #{$studentId}";
        $phone = (string) get_user_meta($studentId, 'phone_number', true);

        $contract = [
            'event'               => 'lecture_completed',
            'recipient_id'        => $studentId,
            'recipient_name'      => $studentName,
            'recipient_phone'     => $phone,
            'template_code'       => 'CNM_LECTURE_COMPLETION_V1',
            'template_parameters' => [
                'student_name'     => $studentName,
                'course_id'        => (int) ($payload['course_id'] ?? 0),
                'course_title'     => (string) ($payload['course_title'] ?? 'Course'),
                'lesson_id'        => (int) ($payload['lesson_id'] ?? 0),
                'lesson_title'     => (string) ($payload['lesson_title'] ?? 'Lesson'),
                'progress_percent' => (float) ($payload['progress_percent'] ?? 100.0),
                'completed_at'     => (string) ($payload['completed_at'] ?? current_time('mysql')),
            ],
            'status'              => 'staged_contract_only',
            'dispatched'          => false,
            'created_at'          => current_time('mysql'),
        ];

        $stagedQueue = get_user_meta($studentId, '_cnm_staged_whatsapp_notifications', true);
        if (!is_array($stagedQueue)) {
            $stagedQueue = [];
        }
        $stagedQueue[] = $contract;
        update_user_meta($studentId, '_cnm_staged_whatsapp_notifications', $stagedQueue);

        return $contract;
    }

    public function awardTestXP(int $studentId, int $scoreId): void {
        if ($scoreId <= 0 || $studentId <= 0) {
            return;
        }
        $container = \CNM\Dashboard\App\Container::getInstance();
        if (!$container->has(\CNM\Dashboard\Services\XPService::class)) {
            throw new \RuntimeException("awardTestXP failed: Required dependency XPService is not registered in container.");
        }
        $xpService = $container->make(\CNM\Dashboard\Services\XPService::class);
        if (!$xpService) {
            throw new \RuntimeException("awardTestXP failed: XPService could not be resolved from container.");
        }

        try {
            $xpService->awardXP(
                $studentId,
                \CNM\Dashboard\Services\XPPolicy::TEST,
                'test',
                (string) $scoreId
            );
        } catch (\Throwable $e) {
            // If already awarded due to unique_student_source, treat as idempotent success
            if (!str_contains($e->getMessage(), 'Duplicate entry') && !str_contains($e->getMessage(), 'unique_student_source')) {
                throw $e;
            }
        }
    }

    /**
     * Process Question Analysis and Weakness Radar for test attempt consumer.
     * Distinguishes genuinely optional extensions from required consumers.
     * Throws RuntimeException if required WeaknessService is unavailable.
     * Propagates execution errors so failed consumer transactions roll back.
     */
    public function processTestAnalysis(int $scoreId, int $studentId, array $incorrectSubTopics): void {
        $container = \CNM\Dashboard\App\Container::getInstance();

        // 1. Optional Extension: QuestionAnalysisInterface (if installed by third-party / extended modules)
        if ($container->has(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)) {
            $analysisService = $container->make(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class);
            if ($analysisService) {
                $analysisService->analyzeAttempt($scoreId, $incorrectSubTopics);
            }
        }

        // 2. Core Required Analysis Consumer: Weakness Radar
        if (!$container->has(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)) {
            throw new \RuntimeException("processTestAnalysis failed: Required dependency WeaknessService is not registered in container.");
        }
        $weaknessService = $container->make(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);
        if (!$weaknessService) {
            throw new \RuntimeException("processTestAnalysis failed: WeaknessService could not be resolved from container.");
        }

        foreach ($incorrectSubTopics as $subTopicId) {
            $weaknessService->evaluateSubTopicGap($studentId, (int) $subTopicId);
        }

        $table_weakness = $this->wpdb->prefix . 'cnm_weakness_nodes';
        $activeWeaknesses = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT sub_topic_id FROM {$table_weakness} WHERE student_id = %d AND node_status = 'Active'",
            $studentId
        )) ?: [];

        foreach ($activeWeaknesses as $subTopicId) {
            if (!in_array((int) $subTopicId, $incorrectSubTopics, true)) {
                $weaknessService->evaluateSubTopicGap($studentId, (int) $subTopicId);
            }
        }
    }

    /**
     * Dispatch domain event for test attempt submission consumer.
     * Resolves EventDispatcherInterface from container and propagates execution errors.
     * Scopes strict throwOnError behavior to this dispatch operation and restores prior setting in finally.
     */
    public function dispatchTestDomainEvent(int $studentId, int $scoreId, array $payload): void {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if (!$container->has(\CNM\Dashboard\Contracts\EventDispatcherInterface::class)) {
            throw new \RuntimeException("dispatchTestDomainEvent failed: Required dependency EventDispatcherInterface is not registered in container.");
        }

        $dispatcher = $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class);
        $attemptData = $payload['attempt_data'] ?? [];
        $attemptData['score_id'] = $scoreId;
        $attemptData['student_id'] = $studentId;

        // Ensure provenance, entry_type and verification status are preserved in event payload
        if (!isset($attemptData['provenance']) && isset($payload['provenance'])) {
            $attemptData['provenance'] = $payload['provenance'];
        }
        if (!isset($attemptData['entry_type'])) {
            if (isset($payload['entry_type'])) {
                $attemptData['entry_type'] = $payload['entry_type'];
            } elseif (isset($payload['submission_type'])) {
                $attemptData['entry_type'] = $payload['submission_type'] === 'native' ? 'native_server_marked' : ($payload['submission_type'] === 'manual' ? 'manual' : 'external_logged');
            }
        }

        // Scope strict error propagation to this worker dispatch operation only
        $prevThrow = false;
        if (method_exists($dispatcher, 'getThrowOnError')) {
            $prevThrow = $dispatcher->getThrowOnError();
        } elseif (method_exists($dispatcher, 'isThrowOnError')) {
            $prevThrow = $dispatcher->isThrowOnError();
        }

        if (method_exists($dispatcher, 'setThrowOnError')) {
            $dispatcher->setThrowOnError(true);
        }

        try {
            $dispatcher->dispatch(new \CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted($studentId, $attemptData));
        } finally {
            if (method_exists($dispatcher, 'setThrowOnError')) {
                $dispatcher->setThrowOnError($prevThrow);
            }
        }
    }

    /**
     * Helper to verify table existence.
     */
    protected function tableExists(string $table): bool {
        return (bool) $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $table));
    }

    /**
     * Dispatch doubt lifecycle event to Learning Ledger atomically.
     * Sole consumer ownership: throws on missing dependencies, false returns or write failures.
     */
    protected function dispatchDoubtJourney(int $studentId, array $payload, ?object $job = null): void {
        // Test hook for failure injection
        if (!empty($payload['test_force_worker_failure'])) {
            throw new \RuntimeException("Simulated worker failure for recovery testing.");
        }

        $container = function_exists('cnm_app') ? \CNM\Dashboard\App\Container::getInstance() : null;
        $ledgerRepo = null;
        if ($container && $container->has(\CNM\Dashboard\Database\LearningLedgerRepository::class)) {
            $ledgerRepo = $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class);
        } elseif (function_exists('cnm_app')) {
            $ledgerRepo = cnm_app(\CNM\Dashboard\Database\LearningLedgerRepository::class);
        }

        if (!$ledgerRepo) {
            throw new \RuntimeException("dispatchDoubtJourney failed: Required dependency LearningLedgerRepository could not be resolved.");
        }

        $eventType = strtoupper((string) ($job->event_type ?? ($payload['event_type'] ?? 'DOUBT_SUBMITTED')));
        $doubtUid = (string) ($payload['doubt_uid'] ?? ($job->action_id ?? ''));

        $eventSuffix = match($eventType) {
            'DOUBT_SUBMITTED' => ':sub',
            'DOUBT_ANSWERED'  => ':ans',
            'DOUBT_RESOLVED'  => ':res',
            'DOUBT_REOPENED'  => ':reop',
            default           => '',
        };

        // For cycle-based transitions (resolve, reopen), append cycle count to distinguish repeated cycles
        $cycleSuffix = '';
        if ($eventType === 'DOUBT_RESOLVED') {
            $cycle = (int) ($payload['cycle'] ?? ($payload['resolution_count'] ?? 1));
            if ($cycle > 1) {
                $cycleSuffix = ":c{$cycle}";
            }
        } elseif ($eventType === 'DOUBT_REOPENED') {
            $cycle = (int) ($payload['cycle'] ?? ($payload['reopen_count'] ?? 1));
            if ($cycle > 1) {
                $cycleSuffix = ":c{$cycle}";
            }
        } elseif ($eventType === 'DOUBT_ANSWERED') {
            $replyId = (int) ($payload['reply_id'] ?? 0);
            if ($replyId > 1) {
                $cycleSuffix = ":r{$replyId}";
            }
        }

        $correlationId = $doubtUid . $eventSuffix . $cycleSuffix;

        // Prevent duplicate ledger events for the same doubt lifecycle action
        if (!empty($correlationId)) {
            $existing = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT event_id FROM {$this->wpdb->prefix}cnm_learning_ledger WHERE student_id = %d AND correlation_id = %s LIMIT 1",
                $studentId,
                $correlationId
            ));
            if ($existing) {
                return;
            }
        }

        $subjectName = sanitize_text_field((string) ($payload['subject_name'] ?? 'Academic'));
        $topicName = sanitize_text_field((string) ($payload['topic_name'] ?? 'Lesson'));
        $lessonTitle = sanitize_text_field((string) ($payload['lesson_title'] ?? ''));

        $titles = [
            'DOUBT_SUBMITTED' => "Doubt Raised: {$subjectName}",
            'DOUBT_ANSWERED'  => "Doubt Answered: {$subjectName}",
            'DOUBT_RESOLVED'  => "Doubt Resolved: {$subjectName}",
            'DOUBT_REOPENED'  => "Doubt Reopened: {$subjectName}",
        ];

        $title = $titles[$eventType] ?? "Doubt Activity: {$subjectName}";
        $subtitle = "Academic discussion on {$topicName}" . ($lessonTitle ? " in {$lessonTitle}" : "") . ".";

        $safePayload = [
            'doubt_uid'    => $doubtUid,
            'lesson_id'    => (int) ($payload['lesson_id'] ?? 0),
            'course_id'    => (int) ($payload['course_id'] ?? 0),
            'subject_name' => $subjectName,
            'topic_name'   => $topicName,
            'lesson_title' => $lessonTitle,
            'status'       => (string) ($payload['status'] ?? 'open'),
        ];

        $now = current_time('mysql');
        $saved = $ledgerRepo->recordEvent([
            'student_id'     => $studentId,
            'event_type'     => $eventType,
            'event_version'  => 1,
            'correlation_id' => $correlationId,
            'category'       => 'academic',
            'importance'     => 'medium',
            'title'          => $title,
            'subtitle'       => $subtitle,
            'score'          => 0,
            'xp_earned'      => 0,
            'visibility'     => \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_ALL,
            'payload_json'   => wp_json_encode($safePayload),
            'occurred_at'    => $now,
        ]);

        if ($saved === false || !empty($this->wpdb->last_error)) {
            throw new \RuntimeException("dispatchDoubtJourney failed to persist ledger event: " . ($this->wpdb->last_error ?: 'Unknown database error'));
        }
    }

    /**
     * Stage WhatsApp notification for doubt lifecycle event (strictly non-sensitive).
     */
    protected function stageDoubtWhatsAppNotificationContract(int $studentId, array $payload, ?object $job = null): void {
        $eventType = (string) ($job->event_type ?? ($payload['event_type'] ?? 'doubt_submitted'));
        if (($eventType === 'doubt_replied' || strpos($eventType, 'doubt_reply') !== false) && !$this->isStudentNotificationEnabled($studentId, 'email_doubt_replies')) {
            return;
        }
        $safeParams = [
            'subject_name'    => sanitize_text_field((string) ($payload['subject_name'] ?? 'Academic')),
            'topic_name'      => sanitize_text_field((string) ($payload['topic_name'] ?? 'Lesson')),
            'status'          => sanitize_text_field((string) ($payload['status'] ?? 'open')),
            'lesson_title'    => sanitize_text_field((string) ($payload['lesson_title'] ?? '')),
            'delivery_status' => 'unconfigured',
        ];

        $container = function_exists('cnm_app') ? \CNM\Dashboard\App\Container::getInstance() : null;
        $waService = null;
        if ($container && $container->has(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class)) {
            $waService = $container->make(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
        } elseif ($container && $container->has(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class)) {
            $waService = $container->make(\CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService::class);
        } elseif (function_exists('cnm_app')) {
            $waService = cnm_app(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class);
        }

        if (!$waService) {
            throw new \RuntimeException("stageDoubtWhatsAppNotificationContract failed: Required notification service dependency could not be resolved.");
        }

        $contract = $waService->stageNotificationContract($eventType, $studentId, $safeParams);
        if (empty($contract)) {
            throw new \RuntimeException("stageDoubtWhatsAppNotificationContract failed: Notification contract could not be staged.");
        }
    }

    /**
     * Persist worker execution outcome (success/failure) directly onto order post-processing metadata.
     *
     * @param object $job
     * @param string $status
     * @param string|null $error
     */
    protected function notifyJobOutcome(object $job, string $status, ?string $error = null): void {
        $eventType = $job->event_type ?? ($job->event_name ?? '');
        if ($eventType !== 'admission_completed') {
            return;
        }

        $payload = !empty($job->payload) ? (is_array($job->payload) ? $job->payload : json_decode((string)$job->payload, true)) : [];
        $orderId = (int)($payload['order_id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }

        $orderRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT metadata_json FROM {$this->wpdb->prefix}cnm_orders WHERE id = %d LIMIT 1",
            $orderId
        ));

        if (!$orderRow) {
            return;
        }

        $meta = !empty($orderRow->metadata_json) ? json_decode((string)$orderRow->metadata_json, true) : [];
        $now = current_time('mysql');

        if ($status === 'completed') {
            $meta['post_processing'] = [
                'status'       => 'completed',
                'error'        => null,
                'completed_at' => $now,
            ];
        } else {
            $meta['post_processing'] = [
                'status'    => 'failed',
                'error'     => $error,
                'failed_at' => $now,
            ];
        }

        $this->wpdb->update(
            "{$this->wpdb->prefix}cnm_orders",
            [
                'metadata_json' => wp_json_encode($meta),
                'updated_at'    => $now,
            ],
            ['id' => $orderId]
        );
    }

    /**
     * Synchronize student identity and CRM operational status on verified admission.
     * Durable consumer: CRM failure never undoes verified admission.
     *
     * @param int $studentId
     * @param array $payload
     * @param object|null $job
     * @return array
     */
    public function syncCrmIdentityOnAdmission(int $studentId, array $payload, ?object $job = null): array {
        if (!empty($payload['test_force_crm_failure']) || get_transient('cnm_test_force_crm_failure')) {
            throw new \RuntimeException("Simulated external CRM sync failure.");
        }

        $container = function_exists('cnm_app') ? \CNM\Dashboard\App\Container::getInstance() : null;
        $identityRepo = ($container && $container->has(\CNM\Dashboard\App\Database\IdentityRepository::class))
            ? $container->make(\CNM\Dashboard\App\Database\IdentityRepository::class)
            : new \CNM\Dashboard\App\Database\IdentityRepository($this->wpdb);

        return $identityRepo->syncIdentityOnAdmission($studentId, $payload);
    }

    /**
     * Check if a specific notification category is enabled in student settings.
     * Defaults to true if preference is unspecified.
     *
     * @param int $studentId
     * @param string $type
     * @return bool
     */
    protected function isStudentNotificationEnabled(int $studentId, string $type): bool {
        if ($studentId <= 0) {
            return true;
        }
        if (function_exists('cnm_get_student_preferences')) {
            $prefs = cnm_get_student_preferences($studentId);
            $notifs = $prefs['notifications'] ?? [];
            if (array_key_exists($type, $notifs)) {
                return (bool) $notifs[$type];
            }
        }
        return true;
    }
}