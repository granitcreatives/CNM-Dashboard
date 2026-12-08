<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\XPService;
use CNM\Dashboard\Services\ReadinessService;
use CNM\Dashboard\Journey\JourneyEventDispatcher;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Services\RuntimeMetricsService;
use Throwable;

/**
 * CNM Hardened Runtime Engine
 * Central orchestrator handling transactional security, event versioning, correlation tracing,
 * rich context analysis, analytics tracking, background job queues, rate limiting, and AI context sync.
 */
class RuntimeEngine {
    protected static int $transactionDepth = 0;
    protected static bool $rollbackOnly = false;
    protected static bool $ownsRootTransaction = true;
    protected static ?string $transactionOwner = null;
    protected static array $savepointStack = [];
    protected static array $postCommitCallbacks = [];
    protected static array $postRollbackCallbacks = [];

    public static function getTransactionOwner(): ?string {
        return self::$transactionOwner;
    }

    public static function getPostCommitCallbacks(): array {
        return self::$postCommitCallbacks;
    }

    public static function getPostRollbackCallbacks(): array {
        return self::$postRollbackCallbacks;
    }

    public static function clearCallbacks(): void {
        self::$postCommitCallbacks = [];
        self::$postRollbackCallbacks = [];
    }

    /**
     * Check if an uncoordinated raw external transaction is active on the connection.
     * Raw external transactions are rejected before any Runtime mutation.
     */
    public static function isRawExternalTransactionActive(): bool {
        if (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class)) {
            $entDepth = \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth();
            $externalActive = \CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive();
            if (self::$transactionDepth === 0 && $entDepth === 0 && $externalActive) {
                return true;
            }
        }
        return false;
    }

    protected UniversalToolRepository $toolRepo;
    protected XPService $xpService;
    protected ReadinessService $readinessService;
    protected JourneyEventDispatcher $journeyDispatcher;
    protected CacheInterface $cache;
    protected RuntimeMetricsService $metrics;
    protected array $eventTypesMap = [
        'mission_launch' => [
            'complete' => 'MissionIntentCreated'
        ],
        'bug_tracker' => [
            'complete' => 'BehaviourBugLogged'
        ],
        'power_zone' => [
            'complete' => 'PowerZoneAccepted'
        ],
        'reset_engine' => [
            'autosave' => 'ResetRequested',
            'complete' => 'RecoveryPlanAccepted'
        ],
        'operator_profile' => [
            'complete' => 'BehaviourUpgradeAccepted'
        ],
        'emergency_mode' => [
            'autosave' => 'RecoveryPlanInitiated',
            'complete' => 'RecoveryPlanAccepted'
        ]
    ];

    /**
     * Constructor.
     */
    public function __construct(
        UniversalToolRepository $toolRepo,
        XPService $xpService,
        ReadinessService $readinessService,
        JourneyEventDispatcher $journeyDispatcher,
        CacheInterface $cache,
        RuntimeMetricsService $metrics
    ) {
        $this->toolRepo = $toolRepo;
        $this->xpService = $xpService;
        $this->readinessService = $readinessService;
        $this->journeyDispatcher = $journeyDispatcher;
        $this->cache = $cache;
        $this->metrics = $metrics;
    }

    /**
     * Validate data inputs based on field rules.
     *
     * @param array $data
     * @param array $rules
     * @return array Validation errors list (empty if valid)
     */
    public function validate(array $data, array $rules): array {
        $errors = [];
        foreach ($rules as $field => $rule) {
            if ($rule === 'required') {
                if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null || (is_array($data[$field]) && empty($data[$field]))) {
                    $errors[$field] = "The {$field} field is required.";
                }
            }
        }
        return $errors;
    }

    /**
     * Get or recover soft-deleted active draft state.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @return object|null
     */
    public function loadState(int $studentId, string $toolType, string $toolKey = 'default'): ?object {
        // Record analytics open
        $this->recordToolAnalytics($studentId, $toolType, 'open');
        return $this->toolRepo->getCurrentState($studentId, $toolType, $toolKey, false);
    }

    /**
     * Perform debounced autosave updating Current State and appending a History Snapshot.
     * Protected by transactions, rate limiting, and correlation trace.
     */
    public function autosave(int $studentId, string $toolType, string $toolKey, array $data, float $progress = 0.0, ?string $sessionId = null, string $status = 'draft', array $options = []): array {
        global $wpdb;
        $startTime = microtime(true);

        // Reject raw externally owned transactions before any mutation, state save, or side effect
        if (self::isRawExternalTransactionActive()) {
            return [
                'success' => false,
                'code'    => 409,
                'error'   => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).',
                'message' => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).'
            ];
        }

        // 1. Rate Limiting Check
        $rateLimitKey = "rate_limit:{$studentId}:{$toolType}";
        $requests = (int) $this->cache->get($rateLimitKey);
        if ($requests > 15) {
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Rate limit exceeded. Please wait a moment.',
                'code' => 429
            ];
        }
        $this->cache->set($rateLimitKey, $requests + 1, 60);

        // Generate Correlation ID
        $correlationId = $this->generateUuid();

        // Capture rich event context: state BEFORE transaction
        $before = $this->getStudentStateSummary($studentId);

        // Start Coordinated Transaction
        self::beginTransaction();

        try {
            $options['in_transaction'] = true;
            // Save current state with target status (e.g. planned, draft, etc.)
            $stateId = $this->toolRepo->saveState($studentId, $toolType, $toolKey, $data, $status, $progress, $options);

            // Record Tool Analytics for saved state
            $this->recordToolAnalytics($studentId, $toolType, $status);

            // Record to Event Store with correlation and rich context inside transaction
            $autosaveEvent = 'autosave';
            if (isset($this->eventTypesMap[$toolType]['autosave'])) {
                $autosaveEvent = $this->eventTypesMap[$toolType]['autosave'];
            }

            $this->recordEvent($studentId, $toolType, $autosaveEvent, [
                'state_id' => $stateId,
                'progress' => $progress,
                'before'   => $before,
                'trigger'  => 'autosave'
            ], $sessionId, 1, $correlationId);

            // 4. Persist Durable Outbox Event atomically inside the transaction
            // Replaces transient shutdown function with database-backed durable queue
            if (empty($options['skip_durable_outbox'])) {
                $outboxService = function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class)
                    ? cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class)
                    : new \CNM\Dashboard\Services\OutboxWorkerService();

                $autosaveActionId = "act_autosave_{$toolType}_{$studentId}_{$correlationId}";
                $outboxPayload = [
                    'student_id'     => $studentId,
                    'tool_type'      => $toolType,
                    'tool_key'       => $toolKey,
                    'action_id'      => $autosaveActionId,
                    'state_id'       => $stateId,
                    'data'           => $data,
                    'progress'       => $progress,
                    'status'         => $status,
                    'correlation_id' => $correlationId,
                    'event_type'     => 'tool_autosaved',
                ];

                $outboxService->enqueue($studentId, $toolType, $toolKey, $autosaveActionId, 'tool_autosaved', $outboxPayload, $options);
            }

            // Explicit database write check before commit
            if (!empty($wpdb->last_error)) {
                throw new \Exception('Database error before commit: ' . $wpdb->last_error);
            }

            // Commit Coordinated Transaction
            self::commit();

            // Capture rich event context: state AFTER transaction
            $after = $this->getStudentStateSummary($studentId);

            $this->metrics->incrementMetric('autosave_count');
            $this->metrics->recordMetric('last_autosave_time', (string) (microtime(true) - $startTime));

            return [
                'success'        => true,
                'state_id'       => $stateId,
                'status'         => $status,
                'progress'       => $progress,
                'revision'       => $data['revision'] ?? null,
                'correlation_id' => $correlationId
            ];
        } catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $e) {
            self::rollback();
            error_log('[CNM Runtime Engine] Stale Planner Conflict: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success'           => false,
                'conflict'          => true,
                'code'              => 409,
                'error'             => $e->getMessage(),
                'message'           => $e->getMessage(),
                'current_revision'  => $e->getCurrentRevision(),
                'expected_revision' => $e->getExpectedRevision(),
                'current_data'      => $e->getCurrentData(),
                'stale_data'        => $e->getStaleData()
            ];
        } catch (Throwable $e) {
            self::rollback();
            error_log('[CNM Runtime Engine] Transaction Rollback on Autosave: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error'   => 'Database transaction failed. Prior state preserved. ' . $e->getMessage(),
                'code'    => 500
            ];
        }
    }

    /**
     * Coordinate nested transactions with SAVEPOINT and rollback-only semantics.
     */
    public static function beginTransaction(): void {
        global $wpdb;
        $entCoordinatorActive = (
            class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) &&
            \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0
        );
        $externalActive = (
            class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) &&
            \CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive()
        );

        if (self::$transactionDepth === 0) {
            if ($entCoordinatorActive) {
                // Coordinate directly with EntitlementRepository
                self::$transactionOwner = 'entitlement';
                self::$ownsRootTransaction = false;
                $entRepo = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class))
                    ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
                    : new \CNM\Dashboard\Database\EntitlementRepository();
                $entRepo->beginTransaction();
                self::$transactionDepth = 1;
                self::$savepointStack = ['cnm_ent_coordinated'];
                self::$rollbackOnly = false;
                self::$postCommitCallbacks = [];
                self::$postRollbackCallbacks = [];
            } elseif ($externalActive) {
                // Reject raw externally owned transactions before any mutation
                throw new \RuntimeException("Raw external database transaction detected: mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).");
            } else {
                self::$transactionOwner = 'runtime';
                self::$ownsRootTransaction = true;
                $res = $wpdb->query('START TRANSACTION');
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \Exception("RuntimeEngine: Failed to start database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                // Update bookkeeping strictly AFTER SQL succeeds
                self::$transactionDepth = 1;
                self::$savepointStack = [];
                self::$rollbackOnly = false;
                self::$postCommitCallbacks = [];
                self::$postRollbackCallbacks = [];
            }
        } else {
            $savepoint = 'cnm_sp_' . self::$transactionDepth;
            $res = $wpdb->query("SAVEPOINT {$savepoint}");
            if ($res === false || !empty($wpdb->last_error)) {
                throw new \Exception("RuntimeEngine: Failed to create savepoint {$savepoint}: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }
            // Update bookkeeping strictly AFTER SQL succeeds
            self::$transactionDepth++;
            self::$savepointStack[] = $savepoint;
        }
    }

    /**
     * Commit current transaction level. On outermost commit, dispatches all deferred post-commit callbacks.
     * Keeps transaction bookkeeping intact until SQL succeeds.
     */
    public static function commit(): void {
        global $wpdb;
        if (self::$transactionDepth <= 0) {
            return;
        }

        if (self::$rollbackOnly) {
            self::rollback();
            throw new \Exception("RuntimeEngine: Cannot commit transaction marked rollback-only due to nested failure.");
        }

        if (self::$transactionDepth === 1) {
            $owner = self::$transactionOwner;
            if ($owner === 'runtime') {
                $res = $wpdb->query('COMMIT');
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \Exception("RuntimeEngine: Failed to commit database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                // Update bookkeeping strictly AFTER SQL succeeds
                self::$transactionDepth = 0;
                self::$savepointStack = [];
                self::$transactionOwner = null;
                self::$ownsRootTransaction = false;

                $callbacks = self::$postCommitCallbacks;
                self::$postCommitCallbacks = [];
                self::$postRollbackCallbacks = [];
                foreach ($callbacks as $cb) {
                    try {
                        $cb();
                    } catch (\Throwable $e) {
                        error_log("[CNM Runtime Engine] Post-commit callback error: " . $e->getMessage());
                    }
                }
            } elseif ($owner === 'entitlement') {
                $entRepo = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class))
                    ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
                    : new \CNM\Dashboard\Database\EntitlementRepository();
                $entRepo->commitTransaction();
                self::$transactionDepth = 0;
                self::$savepointStack = [];
                self::$transactionOwner = null;
                self::$ownsRootTransaction = false;
            }
        } else {
            $savepoint = !empty(self::$savepointStack) ? end(self::$savepointStack) : ('cnm_sp_' . (self::$transactionDepth - 1));
            if ($savepoint && $savepoint !== 'cnm_ent_coordinated') {
                $res = $wpdb->query("RELEASE SAVEPOINT {$savepoint}");
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \Exception("RuntimeEngine: Failed to release savepoint {$savepoint}: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
            }
            array_pop(self::$savepointStack);
            self::$transactionDepth--;
        }
    }

    /**
     * Rollback current transaction level.
     * Inner rollbacks restore savepoint and mark transaction as rollback-only.
     * Keeps transaction bookkeeping intact until SQL succeeds.
     */
    public static function rollback(): void {
        global $wpdb;
        if (self::$transactionDepth <= 0) {
            return;
        }

        if (self::$transactionDepth === 1) {
            $owner = self::$transactionOwner;
            if ($owner === 'runtime') {
                $res = $wpdb->query('ROLLBACK');
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \Exception("RuntimeEngine: Failed to rollback database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                // Update bookkeeping strictly AFTER SQL succeeds
                self::$transactionDepth = 0;
                self::$savepointStack = [];
                self::$rollbackOnly = false;
                self::$transactionOwner = null;
                self::$ownsRootTransaction = false;

                self::$postCommitCallbacks = [];
                $callbacks = self::$postRollbackCallbacks;
                self::$postRollbackCallbacks = [];
                foreach ($callbacks as $cb) {
                    try {
                        $cb();
                    } catch (\Throwable $e) {
                        error_log("[CNM Runtime Engine] Post-rollback callback error: " . $e->getMessage());
                    }
                }
            } elseif ($owner === 'entitlement') {
                $entRepo = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class))
                    ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
                    : new \CNM\Dashboard\Database\EntitlementRepository();
                $entRepo->rollbackTransaction();
                self::$transactionDepth = 0;
                self::$savepointStack = [];
                self::$rollbackOnly = false;
                self::$transactionOwner = null;
                self::$ownsRootTransaction = false;
            } else {
                self::$transactionDepth = 0;
                self::$savepointStack = [];
                self::$rollbackOnly = false;
                self::$transactionOwner = null;
                self::$ownsRootTransaction = false;
            }
        } else {
            $savepoint = !empty(self::$savepointStack) ? end(self::$savepointStack) : ('cnm_sp_' . (self::$transactionDepth - 1));
            if ($savepoint && $savepoint !== 'cnm_ent_coordinated') {
                $res = $wpdb->query("ROLLBACK TO SAVEPOINT {$savepoint}");
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \Exception("RuntimeEngine: Failed to rollback to savepoint {$savepoint}: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
            }
            array_pop(self::$savepointStack);
            self::$transactionDepth--;
            self::$rollbackOnly = true;
        }
    }

    public static function commitTransaction(): void {
        self::commit();
    }

    public static function rollbackTransaction(): void {
        self::rollback();
    }

    /**
     * Register a callback to execute strictly after the outermost transaction commits.
     */
    public static function registerPostCommitCallback(callable $cb): void {
        if (self::$transactionOwner === 'entitlement' || (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0)) {
            \CNM\Dashboard\Database\EntitlementRepository::registerPostCommitCallback($cb);
            return;
        }
        self::$postCommitCallbacks[] = $cb;
    }

    /**
     * Register a callback to execute strictly after the outermost transaction rolls back.
     */
    public static function registerPostRollbackCallback(callable $cb): void {
        if (self::$transactionOwner === 'entitlement' || (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0)) {
            \CNM\Dashboard\Database\EntitlementRepository::registerPostRollbackCallback($cb);
            return;
        }
        self::$postRollbackCallbacks[] = $cb;
    }

    /**
     * Get current transaction nesting depth.
     */
    public static function getTransactionDepth(): int {
        return self::$transactionDepth;
    }

    /**
     * Check if current transaction is marked rollback-only.
     */
    public static function isRollbackOnly(): bool {
        return self::$rollbackOnly;
    }

    /**
     * Mark current transaction as rollback-only.
     */
    public static function setRollbackOnly(bool $flag = true): void {
        self::$rollbackOnly = $flag;
    }

    /**
     * Reset transaction state (for test cleanup).
     */
    public static function resetTransactionState(): void {
        self::$transactionDepth = 0;
        self::$rollbackOnly = false;
        self::$ownsRootTransaction = true;
        self::$transactionOwner = null;
        self::$savepointStack = [];
        self::$postCommitCallbacks = [];
        self::$postRollbackCallbacks = [];
    }

    /**
     * Mark a tool interaction complete, award XP, fire Journey event, trigger readiness recalculation.
     * Fully protected by transactions, idempotency guards, and correlation tracing.
     */
    public function complete(int $studentId, string $toolType, string $toolKey, array $data, int $xpAmount = 0, string $sourceId = '', ?string $sessionId = null, array $options = []): array {
        global $wpdb;
        $startTime = microtime(true);

        // Reject raw externally owned transactions before any mutation, state save, or lock acquisition
        if (self::isRawExternalTransactionActive()) {
            return [
                'success' => false,
                'code'    => 409,
                'error'   => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).',
                'message' => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).'
            ];
        }

        // Resolve XP Policy dynamically
        $xpPolicy = $this->resolveXPPolicy($toolType);
        if ($xpPolicy) {
            $xpAmount = $xpPolicy->calculateXP($data);
        }

        // Action identity and outbox service resolution
        $actionId = !empty($sourceId) ? $sourceId : ($options['action_id'] ?? ($data['action_id'] ?? ($data['idempotency_key'] ?? '')));
        if (empty($actionId) && !empty($options['durable_outbox'])) {
            // Issue a unique logical-action identity scoped to student and tool (no payload-only fallback)
            $actionId = "act_{$toolType}_{$studentId}_" . wp_generate_uuid4();
        }

        // MySQL Advisory Lock: Serialize identity acceptance before authoritative writes
        $lockName = null;
        if (!empty($actionId)) {
            $lockName = "cnm_act_{$studentId}_" . md5($actionId);
            $lockAcquired = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));
            if ($lockAcquired != 1) {
                return [
                    'success' => false,
                    'error'   => "Could not acquire advisory lock for action identity '{$actionId}'.",
                    'code'    => 503
                ];
            }
        }

        try {
            $outboxService = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class))
                ? cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class)
                : new \CNM\Dashboard\Services\OutboxWorkerService();

            if (isset($options['outbox_table'])) {
                $outboxService->setTableName($options['outbox_table']);
            }

            // Validate action identity if durable outbox is enabled
            if (!empty($actionId) && !empty($options['durable_outbox'])) {
                try {
                    $idempotentCheck = $outboxService->checkActionIdentity($actionId, $studentId, $toolType, $toolKey, $data);
                    if ($idempotentCheck !== null && !empty($idempotentCheck['is_duplicate'])) {
                        $recalcStatus = $outboxService->getRecalculationStatus($studentId, $actionId);
                        return [
                            'success'               => true,
                            'status'                => 'completed',
                            'idempotent_replay'     => true,
                            'message'               => 'Idempotent request: completion already processed.',
                            'xp_awarded'            => false,
                            'xp_amount'             => 0,
                            'action_id'             => $actionId,
                            'readiness_status'      => 'unchanged',
                            'readiness_delta'       => 0,
                            'delta'                 => 0,
                            'recalculation_pending' => $recalcStatus['pending'],
                            'recalculation_status'  => $recalcStatus['status'],
                        ];
                    }
                } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
                    return [
                        'success'          => false,
                        'conflict'         => true,
                        'code'             => 409,
                        'error'            => $e->getMessage(),
                        'message'          => $e->getMessage(),
                        'conflict_details' => $e->getConflictDetails(),
                    ];
                }
            }

            // Legacy / fallback XP Idempotency check: verify if XP has already been awarded for this specific actionId / sourceId
            if (!empty($actionId) && $xpAmount > 0) {
                $table_xp = $wpdb->prefix . 'cnm_xp_transactions';
                $alreadyAwarded = $wpdb->get_var($wpdb->prepare(
                    "SELECT transaction_id FROM {$table_xp} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
                    $studentId, $toolType, $actionId
                ));
                if ($alreadyAwarded) {
                    return [
                        'success'    => true,
                        'status'     => 'completed',
                        'message'    => 'Idempotent request: completion already processed.',
                        'xp_awarded' => false,
                        'xp_amount'  => 0,
                        'action_id'  => $actionId,
                    ];
                }
            }

            $correlationId = $this->generateUuid();
            $before = $this->getStudentStateSummary($studentId);

            // Coordinated nested transaction using savepoints and rollback-only tracking
            self::beginTransaction();

            $stateId = null;
            $xpAwarded = false;
            $outboxEnqueued = false;

            try {
                $options['in_transaction'] = true;
                // 1. Save completed state
                $stateId = $this->toolRepo->saveState($studentId, $toolType, $toolKey, $data, 'completed', 100.0, $options);

                // 2. Award XP inside the same transaction
                if ($xpAmount > 0 && !empty($actionId)) {
                    $xpAwarded = $this->xpService->awardXP($studentId, $xpAmount, $toolType, $actionId);
                }

                // 3. Record Tool Analytics completion count
                $this->recordToolAnalytics($studentId, $toolType, 'complete');

                // 4. Record Event Store inside the active transaction
                $eventType = 'completed';
                if (isset($this->eventTypesMap[$toolType]['complete'])) {
                    $eventType = $this->eventTypesMap[$toolType]['complete'];
                }

                $eventSuccess = $this->recordEvent($studentId, $toolType, $eventType, [
                    'state_id'       => $stateId,
                    'xp_earned'      => $xpAmount,
                    'before'         => $before,
                    'trigger'        => 'complete',
                    'action_id'      => $actionId,
                    'correlation_id' => $correlationId,
                ], $sessionId, 1, $correlationId);

                if (!$eventSuccess && empty($options['skip_event_store'])) {
                    throw new \Exception("RuntimeEngine: Failed to record completion event.");
                }

                // 5. Persist Durable Outbox Event atomically inside the transaction
                if (!empty($options['durable_outbox'])) {
                    $effectiveActionId = $actionId;
                    $outboxPayload = [
                        'student_id'     => $studentId,
                        'tool_type'      => $toolType,
                        'tool_key'       => $toolKey,
                        'action_id'      => $effectiveActionId,
                        'state_id'       => $stateId,
                        'data'           => $data,
                        'xp_amount'      => $xpAmount,
                        'correlation_id' => $correlationId,
                        'test_force_processing_failure' => !empty($data['test_force_processing_failure']) || !empty($options['test_force_processing_failure']),
                        'test_force_outbox_failure'     => !empty($data['test_force_outbox_failure']) || !empty($options['test_force_outbox_failure']),
                    ];
                    $outboxService->enqueue($studentId, $toolType, $toolKey, $effectiveActionId, 'tool_completed', $outboxPayload, $options);
                    $outboxEnqueued = true;
                }

                // POST-COMMIT: Defer hook execution strictly until outermost transaction commits
                self::registerPostCommitCallback(function() use ($studentId, $toolType, $data, $stateId) {
                    try {
                        do_action("cnm_{$toolType}_completed", $studentId, $data, $stateId);
                    } catch (\Throwable $hookEx) {
                        error_log("[CNM Runtime Engine] Post-commit hook failure (completion preserved): " . $hookEx->getMessage());
                    }
                });

                // Force testing exception after XP calculation if flag is set
                if (isset($data['test_force_rollback']) && $data['test_force_rollback']) {
                    throw new \Exception('Forced testing exception after XP calculation.');
                }

                // Explicit database write check before commit
                if (!empty($wpdb->last_error)) {
                    throw new \Exception('Database error before commit: ' . $wpdb->last_error);
                }

                // Commit current transaction level (releases savepoint or outer COMMIT)
                self::commit();
            } catch (Throwable $txnEx) {
                self::rollback();
                // Reconcile and invalidate cached XP totals after rolled-back transaction
                $this->xpService->reconcileAfterRollback($studentId);
                throw $txnEx;
            }

            // Refresh state summary after hooks have executed to capture genuine updates
            $after = $this->getStudentStateSummary($studentId);

            $this->metrics->incrementMetric('completion_count');
            $this->metrics->recordMetric('last_completion_time', (string) (microtime(true) - $startTime));

            // Readiness Delta Calculation (honest measured values, never fabricated)
            $readinessBefore = $before['readiness'] ?? null;
            $readinessAfter = $after['readiness'] ?? null;

            if ($readinessBefore === null || $readinessAfter === null) {
                $delta = null;
                $readinessStatus = 'unavailable';
            } else {
                $delta = (int) $readinessAfter - (int) $readinessBefore;
                $readinessStatus = ($delta === 0) ? 'unchanged' : 'updated';
            }

            // Recalculation scheduling status
            if (isset($options['recalculation_scheduled'])) {
                $recalculationPending = (bool) $options['recalculation_scheduled'];
                $recalculationStatus = $recalculationPending ? 'pending' : 'not_scheduled';
            } elseif (isset($options['recalculation_status'])) {
                $recalculationStatus = (string) $options['recalculation_status'];
                $recalculationPending = ($recalculationStatus === 'pending') ? true : (($recalculationStatus === 'completed' || $recalculationStatus === 'not_scheduled') ? false : null);
            } elseif ($outboxEnqueued) {
                $recalculationPending = true;
                $recalculationStatus = 'pending';
            } else {
                $recalculationStatus = 'unknown';
                $recalculationPending = null;
            }

            $analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
            $unlockedBadges = $analytics ? $analytics->getUnlockedBadges($studentId) : [];

            return [
                'success'               => true,
                'state_id'              => $stateId,
                'status'                => 'completed',
                'action_id'             => $actionId,
                'revision'              => $data['revision'] ?? null,
                'xp_awarded'            => $xpAwarded,
                'xp_amount'             => $xpAmount,
                'correlation_id'        => $correlationId,
                'readiness_before'      => $readinessBefore,
                'readiness_after'       => $readinessAfter,
                'readiness_delta'       => $delta,
                'delta'                 => $delta !== null ? $delta : 0,
                'readiness_status'      => $readinessStatus,
                'recalculation_pending' => $recalculationPending,
                'recalculation_status'  => $recalculationStatus,
                'badges'                => $unlockedBadges,
            ];
        } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
            error_log('[CNM Runtime Engine] Action Conflict on Complete: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success'          => false,
                'conflict'         => true,
                'code'             => 409,
                'error'            => $e->getMessage(),
                'message'          => $e->getMessage(),
                'conflict_details' => $e->getConflictDetails(),
            ];
        } catch (\CNM\Dashboard\Exceptions\StalePlannerConflictException $e) {
            error_log('[CNM Runtime Engine] Stale Planner Conflict on Complete: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success'           => false,
                'conflict'          => true,
                'code'              => 409,
                'error'             => $e->getMessage(),
                'message'           => $e->getMessage(),
                'current_revision'  => $e->getCurrentRevision(),
                'expected_revision' => $e->getExpectedRevision(),
                'current_data'      => $e->getCurrentData(),
                'stale_data'        => $e->getStaleData()
            ];
        } catch (Throwable $e) {
            error_log('[CNM Runtime Engine] Transaction Rollback on Complete: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error'   => 'Database transaction failed. Completion aborted: ' . $e->getMessage(),
                'code'    => 500
            ];
        } finally {
            if ($lockName !== null) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Soft delete active current state, logs cancellation in Event Store.
     */
    public function cancel(int $studentId, string $toolType, string $toolKey = 'default', ?string $sessionId = null): array {
        global $wpdb;

        // Reject raw externally owned transactions before any mutation, state change, or side effect
        if (self::isRawExternalTransactionActive()) {
            return [
                'success' => false,
                'code'    => 409,
                'error'   => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).',
                'message' => 'Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).'
            ];
        }

        $correlationId = $this->generateUuid();
        $before = $this->getStudentStateSummary($studentId);

        self::beginTransaction();

        try {
            $success = $this->toolRepo->softDeleteState($studentId, $toolType, $toolKey);

            if ($success) {
                // Record Tool Analytics abandonment
                $this->recordToolAnalytics($studentId, $toolType, 'cancel');
                self::commit();

                $after = $this->getStudentStateSummary($studentId);

                $this->recordEvent($studentId, $toolType, 'cancelled', [
                    'before' => $before,
                    'after' => $after,
                    'trigger' => 'cancel'
                ], $sessionId, 1, $correlationId);

                do_action("cnm_{$toolType}_cancelled", $studentId);

                // Rebuild snapshot
                $this->updateDashboardSnapshot($studentId);
            } else {
                self::rollback();
            }

            return [
                'success' => $success,
                'status' => 'cancelled',
                'correlation_id' => $correlationId
            ];
        } catch (Throwable $e) {
            self::rollback();
            error_log('[CNM Runtime Engine] Transaction Rollback on Cancel: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Database transaction failed. Cancellation aborted.',
                'code' => 500
            ];
        }
    }

    /**
     * Log a clean, immutable record of any student interaction to the Global Event Store.
     * Supporting Event Versioning, Correlation IDs, and Metadata context.
     */
    public function recordEvent(int $studentId, string $toolName, string $eventType, array $payload, ?string $sessionId = null, int $eventVersion = 1, ?string $correlationId = null): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_events';

        $uuid = $this->generateUuid();
        $now = current_time('mysql');

        // Detect device / browser
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        $deviceType = $this->getDeviceType($userAgent);
        $browser = $this->getBrowser($userAgent);
        $version = cnm_config('app.version', '1.0.0');

        $inserted = $wpdb->insert($table, [
            'event_uuid' => $uuid,
            'event_version' => $eventVersion,
            'correlation_id' => $correlationId ?: $uuid,
            'event_name' => $eventType,
            'student_id' => $studentId,
            'tool_name' => $toolName,
            'event_type' => $eventType,
            'payload_json' => json_encode($payload),
            'occurred_at' => $now,
            'created_at' => $now,
            'session_id' => $sessionId ?: (session_id() ?: null),
            'device_type' => $deviceType,
            'browser' => $browser,
            'application_version' => $version
        ]);

        $this->metrics->incrementMetric('event_throughput');

        return (bool) $inserted;
    }

    /**
     * Recompute and save the student's unified aggregated dashboard snapshot.
     * Extended with cognitive trends, weekly XP metrics, and next recommendations.
     */
    public function updateDashboardSnapshot(int $studentId): bool {
        global $wpdb;
        $now = current_time('mysql');
        $startTime = microtime(true);
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';

        $snapshot = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        // 1. Readiness
        $readiness = $wpdb->get_row($wpdb->prepare(
            "SELECT readiness_score, readiness_state FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $readinessScore = $readiness ? (int) $readiness->readiness_score : 0;
        $readinessState = $readiness ? $readiness->readiness_state : 'Getting Started';

        // 2. Rank
        $rank = $wpdb->get_row($wpdb->prepare(
            "SELECT predicted_rank, potential_rank FROM {$wpdb->prefix}cnm_rank_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $predictedRank = $rank ? $rank->predicted_rank : 'Foundation Band';
        $potentialRank = $rank ? $rank->potential_rank : 'Foundation Band';

        // 3. XP & Level
        $totalXp = $this->xpService->getTotalXP($studentId);
        $level = (int) floor(sqrt($totalXp) / 10) + 1;

        // 4. Streak
        $streak = $wpdb->get_var($wpdb->prepare(
            "SELECT current_streak FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $streakCount = $streak ? (int) $streak : 0;

        // 5. Today's Missions
        $today = date('Y-m-d');
        $missions = $wpdb->get_results($wpdb->prepare(
            "SELECT mission_slot, mission_title, mission_category, xp_reward, is_completed, mission_status FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s",
            $studentId, $today
        ), ARRAY_A) ?: [];
        $todaysMissionsJson = json_encode($missions);

        // 6. Active Focus Session
        $activeFocus = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_focus_sessions_active WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);
        $activeFocusJson = $activeFocus ? json_encode($activeFocus) : null;

        // 7. Confidence Average
        $confidenceAvg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(confidence_score) FROM {$wpdb->prefix}cnm_confidence_logs WHERE student_id = %d",
            $studentId
        ));
        $confidenceAverage = $confidenceAvg ? (float) $confidenceAvg : 0.00;

        // 8. Weakness Count
        $weaknessCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_weakness_nodes WHERE student_id = %d AND node_status = 'active'",
            $studentId
        ));

        // 9. Latest Brain Dump
        $latestDump = $wpdb->get_row($wpdb->prepare(
            "SELECT reflection_text, logged_at FROM {$wpdb->prefix}cnm_brain_dump_logs WHERE student_id = %d ORDER BY logged_at DESC LIMIT 1",
            $studentId
        ));
        $latestBrainDumpJson = $latestDump ? json_encode([
            'reflection_text' => $latestDump->reflection_text,
            'logged_at' => $latestDump->logged_at
        ]) : null;

        // 10. Notifications
        $notifications = $wpdb->get_results($wpdb->prepare(
            "SELECT notification_id, title, content, status, created_at FROM {$wpdb->prefix}cnm_notifications WHERE recipient_id = %d ORDER BY created_at DESC LIMIT 5",
            $studentId
        ), ARRAY_A) ?: [];
        $notificationsJson = json_encode($notifications);

        // 11. Extra Snapshot Parameters for Hardening
        $lastEventTime = $wpdb->get_var($wpdb->prepare(
            "SELECT occurred_at FROM {$wpdb->prefix}cnm_events WHERE student_id = %d ORDER BY occurred_at DESC LIMIT 1",
            $studentId
        ));
        $lastActivity = $lastEventTime ?: $now;

        $lastEventTool = $wpdb->get_var($wpdb->prepare(
            "SELECT tool_name FROM {$wpdb->prefix}cnm_events WHERE student_id = %d ORDER BY occurred_at DESC LIMIT 1",
            $studentId
        ));
        $activeTool = $activeFocus ? 'focus_block' : ($lastEventTool ?: 'dashboard');

        // Daily focus time
        $dailyFocusSeconds = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(duration_seconds) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND DATE(completed_at) = CURDATE()",
            $studentId
        ));

        // Today's XP
        $todayXp = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND DATE(earned_at) = CURDATE()",
            $studentId
        ));

        // Weekly XP
        $weeklyXp = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND earned_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId
        ));

        // Consistency score
        $completedMissions = count(array_filter($missions, fn($m) => !empty($m['is_completed'])));
        $totalMissions = count($missions);
        $consistencyScore = $totalMissions > 0 ? (int) round(($completedMissions / $totalMissions) * 100) : 0;

        // Next recommended action
        $nextRecommendedAction = 'Start a high-focus Study Block to keep your streak alive!';

        // Check for next uncompleted lecture in student's actively entitled courses
        $nextLectureAction = null;
        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_course_lessons'")) {
            $entRepo = (function_exists('cnm_app') && cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class))
                ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
                : new \CNM\Dashboard\Database\EntitlementRepository();
            $courseRepo = new \CNM\Dashboard\Database\CourseRepository($entRepo, $wpdb);
            $accessibleCourses = $courseRepo->getAccessibleCourses($studentId);

            if (!empty($accessibleCourses)) {
                $accessibleCourseIds = array_map('intval', array_column($accessibleCourses, 'id'));
                $placeholders = implode(',', array_fill(0, count($accessibleCourseIds), '%d'));

                $nextLectureRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT l.id, l.title AS lesson_title, c.title AS course_title
                     FROM {$wpdb->prefix}cnm_course_lessons l
                     INNER JOIN {$wpdb->prefix}cnm_courses c ON c.id = l.course_id
                     LEFT JOIN {$wpdb->prefix}cnm_lecture_progress lp 
                       ON lp.lesson_id = l.id AND lp.student_id = %d
                     WHERE c.status = 'published' AND l.status = 'published'
                       AND c.id IN ({$placeholders})
                       AND (lp.is_completed IS NULL OR lp.is_completed = 0)
                     ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC
                     LIMIT 1",
                    $studentId,
                    ...$accessibleCourseIds
                ));
                if ($nextLectureRow) {
                    $nextLectureAction = "Continue lecture: " . $nextLectureRow->lesson_title . " (" . $nextLectureRow->course_title . ")";
                }
            }
        }

        foreach ($missions as $m) {
            if (!$m['is_completed']) {
                $nextRecommendedAction = "Complete mission: " . $m['mission_title'];
                break;
            }
        }

        if ($nextLectureAction && (empty($missions) || $completedMissions === $totalMissions)) {
            $nextRecommendedAction = $nextLectureAction;
        }

        // Fetch latest Mission Launch & Bug Tracker states to update new snapshot columns
        $missionLaunchState = $this->toolRepo->getCurrentState($studentId, 'mission_launch', 'today');
        $todaysIntent = null;
        $currentMissionText = null;
        $currentChallenge = null;
        if ($missionLaunchState && $missionLaunchState->status === 'completed') {
            $todaysIntent = $missionLaunchState->data_decoded['statement'] ?? null;
            $currentMissionText = $missionLaunchState->data_decoded['topic'] ?? null;
            if (!$currentMissionText) {
                $todayDate = date('Y-m-d');
                $missionRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT mission_title FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s ORDER BY mission_slot ASC LIMIT 1",
                    $studentId, $todayDate
                ));
                if ($missionRow) {
                    $currentMissionText = $missionRow->mission_title;
                }
            }
            $currentChallenge = $missionLaunchState->data_decoded['challenge'] ?? null;
        }

        $bugTrackerState = $this->toolRepo->getCurrentState($studentId, 'bug_tracker', 'today');
        $latestBug = null;
        $riskLevel = 'Low';
        $behaviourTrend = null;
        $suggestedRecovery = null;
        $latestBug = null;
        $suggestedRecovery = null;
        if ($bugTrackerState && $bugTrackerState->status === 'completed') {
            $bugData = $bugTrackerState->data_decoded;
            $behaviors = $bugData['behaviors'] ?? [];
            $causes = $bugData['causes'] ?? [];
            $latestBug = "Behavior: " . implode(', ', $behaviors) . " | Cause: " . implode(', ', $causes);
            $suggestedRecovery = $bugData['action_plan'] ?? '';
        }

        // Fetch latest completed state of Power Zone
        $powerZoneState = $this->toolRepo->getCurrentState($studentId, 'power_zone', 'today');
        $activeStudyRecommendation = null;
        $todaysPriority = null;
        if ($powerZoneState && $powerZoneState->status === 'completed') {
            $pzData = $powerZoneState->data_decoded;
            $activeStudyRecommendation = $pzData['recommended_action'] ?? null;
            $todaysPriority = ($pzData['subject'] ?? '') . ' | ' . ($pzData['chapter'] ?? '');
            if ($activeStudyRecommendation) {
                $nextRecommendedAction = "Power Zone Focus: " . $activeStudyRecommendation;
            }
        }

        // Fetch latest completed state of Reset Engine
        $resetEngineState = $this->toolRepo->getCurrentState($studentId, 'reset_engine', 'today');
        $recoveryStatus = 'Normal';
        $emergencyRecoveryScore = 100;
        if ($resetEngineState && $resetEngineState->status === 'completed') {
            $recoveryStatus = 'Active Recovery';
        }

        // Calculate dynamic behavior stability & recovery metrics
        $totalBugsCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d AND status = 'open'",
            $studentId
        ));

        $totalResets = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'",
            $studentId
        ));

        $focusStats = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as total, SUM(CASE WHEN completion_status IN ('completed', 'finished_early') THEN 1 ELSE 0 END) as completed
             FROM {$wpdb->prefix}cnm_focus_sessions
             WHERE student_id = %d",
            $studentId
        ));

        $behaviourStability = 100;
        $behaviourStability -= ($totalBugsCount * 8);
        $behaviourStability += ($totalResets * 6);
        
        if ($focusStats && $focusStats->total > 0) {
            $focusRate = ($focusStats->completed / $focusStats->total) * 100;
            if ($focusRate < 80) {
                $behaviourStability -= 15;
            } else {
                $behaviourStability += 5;
            }
        }
        $behaviourStability = max(30, min(100, $behaviourStability));

        $emergencyRecoveryScore = min(100, 60 + ($totalResets * 10));

        $riskLevel = 'Low';
        $behaviourTrend = 'Behavior pattern remains stable.';
        if ($behaviourStability < 50) {
            $riskLevel = 'High';
            $behaviourTrend = 'Instability detected in focus habits.';
        } elseif ($behaviourStability < 80) {
            $riskLevel = 'Medium';
            $behaviourTrend = 'Minor focus drops recorded. Recovery resets active.';
        }

        // Compile Operator Profile behavioural identity
        $profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
        $profile = $profileService->generateProfile($studentId);

        if ($profile['identity_changed']) {
            $this->recordEvent($studentId, 'operator_profile', 'OperatorIdentityChanged', [
                'new_identity' => $profile['operator_identity'],
                'confidence' => $profile['identity_confidence']
            ]);
            $this->recordEvent($studentId, 'operator_profile', 'BehaviourProfileRefreshed', [
                'identity' => $profile['operator_identity']
            ]);
        } else {
            $prevStability = $snapshot ? (int) $snapshot->behaviour_stability : 100;
            if (abs($behaviourStability - $prevStability) >= 15) {
                $this->recordEvent($studentId, 'operator_profile', 'BehaviourPatternUpdated', [
                    'stability' => $behaviourStability
                ]);
            }
        }

        // Upsert snapshot table
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT student_id FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        $data = [
            'readiness_score' => $readinessScore,
            'readiness_state' => $readinessState,
            'predicted_rank' => $predictedRank,
            'potential_rank' => $potentialRank,
            'xp_total' => $totalXp,
            'level' => $level,
            'streak' => $streakCount,
            'todays_missions' => $todaysMissionsJson,
            'active_focus_session' => $activeFocusJson,
            'confidence_average' => $confidenceAverage,
            'weakness_count' => $weaknessCount,
            'latest_brain_dump' => $latestBrainDumpJson,
            'notifications' => $notificationsJson,
            'updated_at' => $now,
            'last_activity' => $lastActivity,
            'active_tool' => $activeTool,
            'daily_focus_time' => $dailyFocusSeconds,
            'today_xp' => $todayXp,
            'weekly_xp' => $weeklyXp,
            'consistency_score' => $consistencyScore,
            'next_recommended_action' => $nextRecommendedAction,
            'last_sync' => $now,
            'todays_intent' => $todaysIntent,
            'current_mission' => $currentMissionText,
            'current_challenge' => $currentChallenge,
            'latest_bug' => $latestBug,
            'risk_level' => $riskLevel,
            'behaviour_trend' => $behaviourTrend,
            'suggested_recovery' => $suggestedRecovery,
            'behaviour_stability' => $behaviourStability,
            'active_study_recommendation' => $activeStudyRecommendation,
            'todays_priority' => $todaysPriority,
            'recovery_status' => $recoveryStatus,
            'emergency_recovery_score' => $emergencyRecoveryScore,
            'operator_identity' => $profile['operator_identity'],
            'primary_strength' => $profile['primary_strength'],
            'primary_limitation' => $profile['primary_limitation'],
            'behaviour_summary' => $profile['behaviour_summary'],
            'current_behaviour_focus' => $profile['current_behaviour_focus'],
            'identity_confidence' => $profile['identity_confidence'],
            'profile_last_updated' => $profile['profile_last_updated'],
            'profile_version' => $profile['profile_version']
        ];

        if ($exists) {
            $updated = $wpdb->update($table, $data, ['student_id' => $studentId]);
            $success = ($updated !== false);
        } else {
            $data['student_id'] = $studentId;
            $inserted = $wpdb->insert($table, $data);
            $success = (bool) $inserted;
        }

        // Quietly write to weekly behavioural timeline history
        $historyTable = $wpdb->prefix . 'cnm_behaviour_history';
        $weekNum = (int) date('W');
        $yearNum = (int) date('o');
        $historyExists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$historyTable} WHERE student_id = %d AND week_number = %d AND year_number = %d LIMIT 1",
            $studentId, $weekNum, $yearNum
        ));
        $focusQuality = 100.00;
        if (isset($focusStats->total) && $focusStats->total > 0) {
            $focusQuality = round(($focusStats->completed / $focusStats->total) * 100, 2);
        }
        $historyData = [
            'behaviour_stability' => $behaviourStability,
            'identity' => $profile['operator_identity'],
            'focus_quality' => $focusQuality,
            'discipline_score' => $profile['ai_context']['discipline_score'],
            'confidence' => (int) $confidenceAverage,
            'readiness' => (int) $readinessScore,
            'generated_at' => current_time('mysql')
        ];
        if ($historyExists) {
            $wpdb->update($historyTable, $historyData, [
                'student_id' => $studentId,
                'week_number' => $weekNum,
                'year_number' => $yearNum
            ]);
        } else {
            $historyData['student_id'] = $studentId;
            $historyData['week_number'] = $weekNum;
            $historyData['year_number'] = $yearNum;
            $wpdb->insert($historyTable, $historyData);
        }

        // Invalidate cache
        $this->cache->delete("dashboard:snapshot:{$studentId}");
        $this->cache->delete("dashboard:{$studentId}");

        $this->metrics->recordMetric('last_snapshot_rebuild_time', (string) (microtime(true) - $startTime));
        $this->metrics->incrementMetric('snapshot_rebuilds');

        return $success;
    }

    /**
     * Retrieve the cached or compiled snapshot record for the student dashboard.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getDashboardSnapshot(int $studentId): ?object {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        if (!$row) {
            $this->updateDashboardSnapshot($studentId);
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
                $studentId
            ));
        }

        return $row;
    }

    /**
     * Record Tool Usage Analytics counters in cnm_tool_analytics.
     *
     * @param int    $studentId
     * @param string $toolName
     * @param string $action ('open', 'complete', 'draft', 'cancel')
     */
    public function recordToolAnalytics(int $studentId, string $toolName, string $action): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_tool_analytics';

        $exists = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND tool_name = %s LIMIT 1",
            $studentId, $toolName
        ));

        $now = current_time('mysql');

        $opens = $exists ? (int) $exists->opens : 0;
        $completions = $exists ? (int) $exists->completions : 0;
        $drafts = $exists ? (int) $exists->drafts : 0;
        $daily = $exists ? (int) $exists->daily_usage : 0;
        $weekly = $exists ? (int) $exists->weekly_usage : 0;

        if ($action === 'open') {
            $opens++;
            $daily++;
            $weekly++;
        } elseif ($action === 'complete') {
            $completions++;
        } elseif ($action === 'draft') {
            $drafts++;
        }

        // Completion rates
        $completionRate = $opens > 0 ? ($completions / $opens) * 100 : 0.00;
        $abandonmentRate = $opens > 0 ? (($opens - $completions) / $opens) * 100 : 0.00;

        $data = [
            'opens' => $opens,
            'completions' => $completions,
            'drafts' => $drafts,
            'completion_rate' => $completionRate,
            'abandonment_rate' => $abandonmentRate,
            'daily_usage' => $daily,
            'weekly_usage' => $weekly
        ];

        if ($exists) {
            $wpdb->update($table, $data, [
                'student_id' => $studentId,
                'tool_name' => $toolName
            ]);
        } else {
            $data['student_id'] = $studentId;
            $data['tool_name'] = $toolName;
            $wpdb->insert($table, $data);
        }
    }

    /**
     * Defer secondary score calculations and AI context generation.
     * Legacy shutdown hook replaced by durable transactional outbox work.
     */
    protected function deferCalculation(int $studentId, string $toolType, array $data): void {
        // Deprecated: Autosave now uses durable transactional outbox event 'tool_autosaved'.
    }

    /**
     * Compute subject metrics and sync trends directly to the AI-ready Context Store.
     *
     * @param int $studentId
     */
    public function syncAIContextStore(int $studentId): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_ai_context';

        // 1. Calculate confidence trend (avg confidence over subjects)
        $confAvg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(confidence_score) FROM {$wpdb->prefix}cnm_confidence_logs WHERE student_id = %d",
            $studentId
        ));
        $confidenceTrend = $confAvg ? "Average Confidence at {$confAvg}%" : "No trend calculated yet.";

        // 2. Calculate weak subjects
        $weaknessRows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.subject_name, COUNT(*) as count 
             FROM {$wpdb->prefix}cnm_weakness_nodes w 
             JOIN {$wpdb->prefix}cnm_academic_subjects s ON w.sub_topic_id = s.subject_id 
             WHERE w.student_id = %d AND w.node_status = 'active' 
             GROUP BY s.subject_name",
            $studentId
        )) ?: [];
        $weakList = [];
        foreach ($weaknessRows as $w) {
            $weakList[] = $w->subject_name;
        }
        $weakSubjects = !empty($weakList) ? implode(', ', $weakList) : 'None';

        // Fetch latest Mission Launch completed state
        $missionLaunchState = $this->toolRepo->getCurrentState($studentId, 'mission_launch', 'today');
        $emotion = 'Neutral';
        $confidenceDelta = 0;
        if ($missionLaunchState && $missionLaunchState->status === 'completed') {
            $mood = $missionLaunchState->data_decoded['mood'] ?? 'Okay';
            if ($mood === 'Great') {
                $emotion = 'High Positive';
                $confidenceDelta = 10;
            } elseif ($mood === 'Good') {
                $emotion = 'Positive';
                $confidenceDelta = 5;
            } elseif ($mood === 'Okay') {
                $emotion = 'Neutral';
                $confidenceDelta = 0;
            } else {
                $emotion = 'Struggling';
                $confidenceDelta = -15;
            }
        }

        // Fetch latest Bug Tracker completed state
        $bugTrackerState = $this->toolRepo->getCurrentState($studentId, 'bug_tracker', 'today');
        $behaviourTag = 'Stable';
        $severity = 'Low';
        $recoveryProbability = 90;
        if ($bugTrackerState && $bugTrackerState->status === 'completed') {
            $bugData = $bugTrackerState->data_decoded;
            $behaviors = $bugData['behaviors'] ?? [];
            if (!empty($behaviors)) {
                $behaviourTag = implode(', ', $behaviors);
            }
            
            $cause = $bugData['cause'] ?? 'Unknown';
            if ($cause === 'Social Media' || $cause === 'Phone') {
                $severity = 'Medium';
                $recoveryProbability = 75;
            } elseif ($cause === 'Lack of Sleep' || $cause === 'Stress') {
                $severity = 'High';
                $recoveryProbability = 60;
            } else {
                $severity = 'Low';
                $recoveryProbability = 85;
            }
        }

        $profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
        $profile = $profileService->generateProfile($studentId);
        $aiProfileContext = $profile['ai_context'];

        $aiTelemetry = json_encode(array_merge([
            'emotion' => $emotion,
            'behaviour_tag' => $behaviourTag,
            'severity' => $severity,
            'confidence_delta' => $confidenceDelta,
            'recovery_probability' => $recoveryProbability
        ], $aiProfileContext));

        // Update Context Store
        $now = current_time('mysql');
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT student_id FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        $data = [
            'mood_trend' => 'Mood: ' . $emotion . ' | Delta: ' . $confidenceDelta,
            'confidence_trend' => $confidenceTrend,
            'focus_trend' => 'Calculated average focus stats.',
            'consistency_trend' => 'Consistent check-ins observed.',
            'weak_subjects' => $weakSubjects,
            'strongest_subjects' => 'Subjects without active weakness nodes.',
            'behavioural_changes' => $aiTelemetry,
            'updated_at' => $now
        ];

        if ($exists) {
            $wpdb->update($table, $data, ['student_id' => $studentId]);
        } else {
            $data['student_id'] = $studentId;
            $wpdb->insert($table, $data);
        }
    }

    /**
     * Get brief student performance parameters.
     *
     * @param int $studentId
     * @return array
     */
    public function getStudentStateSummary(int $studentId): array {
        global $wpdb;
        $row = $wpdb->get_var($wpdb->prepare(
            "SELECT readiness_score FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $readiness = ($row !== null && is_numeric($row)) ? (int) $row : null;
        $xp = (int) $this->xpService->getTotalXP($studentId);
        return [
            'readiness' => $readiness,
            'xp' => $xp
        ];
    }

    /**
     * Generate standard UUID v4.
     *
     * @return string
     */
    protected function generateUuid(): string {
        return function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                random_int(0, 0xffff), random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0x0fff) | 0x4000,
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
            );
    }

    /**
     * Detect device type from HTTP User Agent.
     *
     * @param string $userAgent
     * @return string
     */
    protected function getDeviceType(string $userAgent): string {
        $userAgent = strtolower($userAgent);
        if (strpos($userAgent, 'mobile') !== false || strpos($userAgent, 'android') !== false || strpos($userAgent, 'iphone') !== false) {
            return 'mobile';
        }
        if (strpos($userAgent, 'tablet') !== false || strpos($userAgent, 'ipad') !== false) {
            return 'tablet';
        }
        return 'desktop';
    }

    /**
     * Detect browser name from HTTP User Agent.
     *
     * @param string $userAgent
     * @return string
     */
    protected function getBrowser(string $userAgent): string {
        $userAgent = strtolower($userAgent);
        if (strpos($userAgent, 'firefox') !== false) return 'Firefox';
        if (strpos($userAgent, 'chrome') !== false) return 'Chrome';
        if (strpos($userAgent, 'safari') !== false) return 'Safari';
        if (strpos($userAgent, 'opera') !== false || strpos($userAgent, 'opr') !== false) return 'Opera';
        if (strpos($userAgent, 'edge') !== false) return 'Edge';
        return 'Unknown';
    }

    /**
     * Resolve the XP policy class name or instance based on the tool type name.
     *
     * @param string $toolType
     * @return \CNM\Dashboard\Contracts\XPPolicyInterface|null
     */
    public function resolveXPPolicy(string $toolType): ?\CNM\Dashboard\Contracts\XPPolicyInterface {
        switch (strtolower($toolType)) {
            case 'focus_session':
            case 'refocus':
            case 'focus_block':
                return cnm_app(\CNM\Dashboard\Services\FocusBlockXPPolicy::class);
            case 'mission_launch':
                return cnm_app(\CNM\Dashboard\Services\MissionLaunchXPPolicy::class);
            case 'bug_tracker':
                return cnm_app(\CNM\Dashboard\Services\BugTrackerXPPolicy::class);
            case 'power_zone':
                return cnm_app(\CNM\Dashboard\Services\PowerZoneXPPolicy::class);
            case 'reset_engine':
            case 'emergency_mode':
                return cnm_app(\CNM\Dashboard\Services\ResetEngineXPPolicy::class);
            case 'operator_profile':
                return cnm_app(\CNM\Dashboard\Services\OperatorProfileXPPolicy::class);
        }
        return null;
    }
}
