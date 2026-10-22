<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\Auth\AccessPolicy;
use DateTimeInterface;
use DateTimeZone;
use DateTimeImmutable;
use InvalidArgumentException;
use Exception;

/**
 * Entitlement Repository
 *
 * Manages database persistence, validation, caching, and audit logging for student product entitlements.
 * Registration or empty metadata must never imply access (fail closed).
 */
class EntitlementRepository {
    protected string $tableEntitlements;
    protected string $tableAuditLog;

    /**
     * Request-lifecycle in-memory cache: [studentId][productCode] => bool
     *
     * @var array<int, array<string, bool>>
     */
    protected static array $cache = [];

    /**
     * Nested transaction depth tracker.
     */
    protected static int $transactionDepth = 0;
    protected static bool $rollbackOnly = false;
    protected static array $savepointStack = [];
    protected static array $affectedStudentIds = [];
    protected static array $heldLocks = [];
    protected static array $transactionHeldLocks = [];
    protected static bool $queryFilterRegistered = false;
    protected static bool $isCoordinatedTransaction = false;
    protected static bool $externalTransactionActive = false;
    protected static array $postCommitCallbacks = [];
    protected static array $postRollbackCallbacks = [];

    public static function registerPostCommitCallback(callable $callback): void {
        self::$postCommitCallbacks[] = $callback;
    }

    public static function registerPostRollbackCallback(callable $callback): void {
        self::$postRollbackCallbacks[] = $callback;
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

    public function __construct() {
        global $wpdb;
        $this->tableEntitlements = $wpdb->prefix . 'cnm_entitlements';
        $this->tableAuditLog     = $wpdb->prefix . 'cnm_entitlement_audit_log';

        if (!self::$queryFilterRegistered && function_exists('add_filter')) {
            self::$queryFilterRegistered = true;
            add_filter('query', [self::class, 'handleExternalQueryFilter']);
        }
    }

    public static function isCoordinatedTransaction(): bool {
        return self::$isCoordinatedTransaction;
    }

    public static function isExternalTransactionActive(): bool {
        return self::$externalTransactionActive;
    }

    /**
     * Execute a coordinator transaction query with try/finally flag management.
     * Guarantees that self::$isCoordinatedTransaction is reset to false even if a query filter throws.
     *
     * @param string $sql
     * @return mixed
     */
    protected static function executeCoordinatedQuery(string $sql): mixed {
        global $wpdb;
        self::$isCoordinatedTransaction = true;
        try {
            return $wpdb->query($sql);
        } finally {
            self::$isCoordinatedTransaction = false;
        }
    }

    /**
     * Pre-execution query filter.
     * While a coordinated transaction is active, rejects uncoordinated raw
     * START TRANSACTION/BEGIN, COMMIT, full ROLLBACK, and raw savepoint operations before execution.
     * Coordinator-issued statements remain permitted.
     * Detects uncoordinated raw external transactions when depth is 0.
     *
     * @param string $query
     * @return string
     */
    public static function handleExternalQueryFilter(string $query): string {
        if (self::$isCoordinatedTransaction) {
            return $query;
        }

        // Uncoordinated raw SQL statement
        if (self::$transactionDepth > 0) {
            if (preg_match('/^\s*(START\s+TRANSACTION|BEGIN\b)/i', $query)) {
                throw new \RuntimeException("Raw transaction statement rejected: an active coordinated transaction is in progress. External START TRANSACTION or BEGIN is disallowed.");
            }
            if (preg_match('/^\s*COMMIT\b/i', $query)) {
                throw new \RuntimeException("Raw COMMIT rejected: an active coordinated transaction is in progress. Mutations must be committed through EntitlementRepository::commitTransaction().");
            }
            if (preg_match('/^\s*ROLLBACK\b/i', $query) && !preg_match('/SAVEPOINT/i', $query)) {
                throw new \RuntimeException("Raw ROLLBACK rejected: an active coordinated transaction is in progress. Mutations must be rolled back through EntitlementRepository::rollbackTransaction().");
            }
            if (preg_match('/^\s*(SAVEPOINT|RELEASE\s+SAVEPOINT|ROLLBACK\s+TO\s+SAVEPOINT)\b/i', $query)) {
                throw new \RuntimeException("Raw savepoint operation rejected: an active coordinated transaction is in progress. Savepoints are managed exclusively by EntitlementRepository.");
            }
        } else {
            if (preg_match('/^\s*(START\s+TRANSACTION|BEGIN\b)/i', $query)) {
                self::$externalTransactionActive = true;
            } elseif (preg_match('/^\s*COMMIT\b/i', $query)) {
                if (self::$rollbackOnly) {
                    throw new \RuntimeException("Raw COMMIT rejected: transaction has been marked as rollback-only due to an inner failure.");
                }
                self::$externalTransactionActive = false;
            } elseif (preg_match('/^\s*ROLLBACK\b/i', $query) && !preg_match('/SAVEPOINT/i', $query)) {
                self::$externalTransactionActive = false;
            }
        }

        return $query;
    }

    protected static function onOutermostCommit(): void {
        self::$transactionDepth = 0;
        self::$rollbackOnly = false;
        self::$savepointStack = [];

        // Release all locks held during the transaction
        global $wpdb;
        foreach (array_unique(self::$transactionHeldLocks) as $lockName) {
            if (isset(self::$heldLocks[$lockName])) {
                unset(self::$heldLocks[$lockName]);
                $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
        self::$transactionHeldLocks = [];

        // Invalidate caches for all affected students on commit
        foreach (array_keys(self::$affectedStudentIds) as $sId) {
            self::clearCacheStatic((int)$sId);
        }
        self::$affectedStudentIds = [];

        // Execute post-commit callbacks strictly AFTER successful MySQL COMMIT
        $callbacks = self::$postCommitCallbacks;
        self::$postCommitCallbacks = [];
        self::$postRollbackCallbacks = [];
        foreach ($callbacks as $cb) {
            try {
                $cb();
            } catch (\Throwable $e) {
                error_log("[CNM Entitlement Repository] Post-commit callback error: " . $e->getMessage());
            }
        }
    }

    protected static function onOutermostRollback(): void {
        self::$transactionDepth = 0;
        self::$rollbackOnly = false;
        self::$savepointStack = [];

        // Evict all in-memory access cache on rollback to prevent uncommitted dirty reads
        self::$cache = [];

        // Release all locks held during the transaction
        global $wpdb;
        foreach (array_unique(self::$transactionHeldLocks) as $lockName) {
            if (isset(self::$heldLocks[$lockName])) {
                unset(self::$heldLocks[$lockName]);
                $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
        self::$transactionHeldLocks = [];

        // Evict caches for all affected students on rollback
        foreach (array_keys(self::$affectedStudentIds) as $sId) {
            self::clearCacheStatic((int)$sId);
        }
        self::$affectedStudentIds = [];

        // Discard post-commit callbacks and execute post-rollback callbacks strictly AFTER successful MySQL ROLLBACK
        $callbacks = self::$postRollbackCallbacks;
        self::$postCommitCallbacks = [];
        self::$postRollbackCallbacks = [];
        foreach ($callbacks as $cb) {
            try {
                $cb();
            } catch (\Throwable $e) {
                error_log("[CNM Entitlement Repository] Post-rollback callback error: " . $e->getMessage());
            }
        }
    }

    public static function clearCacheStatic(?int $studentId = null): void {
        if ($studentId !== null) {
            unset(self::$cache[$studentId]);
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete("dashboard:{$studentId}", 'cnm_dashboard');
            }
        } else {
            self::$cache = [];
            if (function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }
        }
    }

    public function getTableEntitlements(): string {
        return $this->tableEntitlements;
    }

    public function getTableAuditLog(): string {
        return $this->tableAuditLog;
    }

    /**
     * Get the current nested transaction depth.
     *
     * @return int
     */
    public static function getTransactionDepth(): int {
        return self::$transactionDepth;
    }

    public static function isRollbackOnly(): bool {
        return self::$rollbackOnly;
    }

    public static function setRollbackOnly(bool $val = true): void {
        self::$rollbackOnly = $val;
    }

    public static function resetTransactionState(): void {
        self::$transactionDepth = 0;
        self::$rollbackOnly = false;
        self::$savepointStack = [];
        self::$affectedStudentIds = [];
        self::$heldLocks = [];
        self::$transactionHeldLocks = [];
        self::$cache = [];
        self::$externalTransactionActive = false;
        self::$isCoordinatedTransaction = false;
        self::$postCommitCallbacks = [];
        self::$postRollbackCallbacks = [];
    }

    /**
     * Ensure database transactions are properly coordinated.
     * Rejects unsupported uncoordinated external transactions before mutation.
     */
    protected function assertCoordinatedTransactionState(): void {
        if (self::$transactionDepth === 0 && self::$externalTransactionActive) {
            throw new \RuntimeException("Unsupported transaction state: an externally managed database transaction is active. Mutations must be coordinated using EntitlementRepository transaction methods (beginTransaction/commitTransaction/rollbackTransaction).");
        }
    }

    /**
     * Begin transaction with nesting counter and checked savepoints.
     */
    public function beginTransaction(): void {
        global $wpdb;
        if (self::$transactionDepth === 0) {
            if (self::$externalTransactionActive) {
                throw new \RuntimeException("Unsupported transaction state: an externally managed database transaction is active. Mutations must be coordinated using EntitlementRepository transaction methods (beginTransaction/commitTransaction/rollbackTransaction).");
            }
            $res = self::executeCoordinatedQuery('START TRANSACTION');
            if ($res === false || !empty($wpdb->last_error)) {
                throw new \RuntimeException("Failed to start database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }
            self::$transactionDepth = 1;
            self::$rollbackOnly = false;
            self::$savepointStack = [];
            foreach (array_keys(self::$heldLocks) as $heldLockName) {
                if (!in_array($heldLockName, self::$transactionHeldLocks, true)) {
                    self::$transactionHeldLocks[] = $heldLockName;
                }
            }
        } else {
            // Nested transaction: create a unique savepoint and verify creation
            $spName = 'cnm_sp_' . (self::$transactionDepth + 1) . '_' . wp_rand(10000, 99999);
            $res = self::executeCoordinatedQuery("SAVEPOINT {$spName}");
            if ($res === false || !empty($wpdb->last_error)) {
                throw new \RuntimeException("Failed to create transaction savepoint {$spName}: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }
            self::$transactionDepth++;
            self::$savepointStack[] = $spName;
        }
    }

    /**
     * Commit transaction only when outermost depth is reached.
     * Releasing and checking inner savepoints if nested.
     */
    public function commitTransaction(): void {
        global $wpdb;
        if (self::$transactionDepth <= 0) {
            self::$transactionDepth = 0;
            return;
        }

        if (self::$rollbackOnly) {
            $this->rollbackTransaction();
            throw new \RuntimeException("Transaction cannot be committed because it has been marked as rollback-only due to an inner failure.");
        }

        if (self::$transactionDepth > 1) {
            // Nested commit: release savepoint without committing outer transaction
            $spName = end(self::$savepointStack);
            if ($spName) {
                $res = self::executeCoordinatedQuery("RELEASE SAVEPOINT {$spName}");
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \RuntimeException("Failed to release transaction savepoint {$spName}: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                array_pop(self::$savepointStack);
            }
            self::$transactionDepth = max(1, self::$transactionDepth - 1);
        } elseif (self::$transactionDepth === 1) {
            // Outermost commit: commit transaction
            if (!empty($wpdb->last_error)) {
                $this->rollbackTransaction();
                throw new \RuntimeException("Database error before commit: " . $wpdb->last_error);
            }
            $res = self::executeCoordinatedQuery('COMMIT');
            if ($res === false || !empty($wpdb->last_error)) {
                throw new \RuntimeException("Failed to commit database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }
            // Completion cleanup only after successful MySQL COMMIT execution
            self::onOutermostCommit();
        }
    }

    /**
     * Rollback transaction on failure.
     * Inner rollbacks revert to savepoint, check rollback result, and mark transaction as rollback-only.
     * Retains outer transaction ownership, student locks, and remaining savepoints.
     */
    public function rollbackTransaction(): void {
        global $wpdb;
        if (self::$transactionDepth > 1) {
            // Nested rollback: rollback to savepoint and mark transaction rollback-only
            $spName = end(self::$savepointStack);
            if ($spName) {
                $res = self::executeCoordinatedQuery("ROLLBACK TO SAVEPOINT {$spName}");
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new \RuntimeException("Failed to rollback to savepoint {$spName}: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                array_pop(self::$savepointStack);
            }
            // Retain outer transaction ownership, student locks, and remaining savepoints.
            // Preserve rollback-only enforcement until the actual full rollback.
            self::$rollbackOnly = true;
            self::$transactionDepth = max(1, self::$transactionDepth - 1);
        } elseif (self::$transactionDepth === 1) {
            // Outermost full rollback
            $res = self::executeCoordinatedQuery('ROLLBACK');
            if ($res === false || !empty($wpdb->last_error)) {
                throw new \RuntimeException("Failed to rollback database transaction: " . ($wpdb->last_error ?: 'Unknown DB error'));
            }
            // Completion cleanup only after successful MySQL ROLLBACK execution
            self::onOutermostRollback();
        } else {
            self::$transactionDepth = 0;
        }
    }

    /**
     * Acquire advisory lock for entitlement mutations on a student.
     * Enforces that lock is only acquired if GET_LOCK returns strictly 1.
     * On timeout (0) or error (null), throws RuntimeException with no writes performed.
     *
     * @param int $studentId
     * @param int $timeout Timeout in seconds (default: 5)
     * @return string Lock name
     */
    public function acquireLock(int $studentId, int $timeout = 5): string {
        global $wpdb;
        // Lock name within database limits (length <= 20 chars, max 64)
        $lockName = "cnm_ent_u" . $studentId;

        // Re-entrant lock handling for same connection
        if (isset(self::$heldLocks[$lockName])) {
            self::$heldLocks[$lockName]++;
            if (self::$transactionDepth > 0 && !in_array($lockName, self::$transactionHeldLocks, true)) {
                self::$transactionHeldLocks[] = $lockName;
            }
            return $lockName;
        }

        $result = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockName, $timeout));
        if ($result === null) {
            throw new \RuntimeException("Database error acquiring entitlement advisory lock for student {$studentId}: " . ($wpdb->last_error ?: 'Unknown error'));
        }
        if ((int)$result !== 1) {
            throw new \RuntimeException("Could not acquire entitlement advisory lock for student {$studentId} within {$timeout} seconds (lock busy).");
        }

        self::$heldLocks[$lockName] = 1;
        if (self::$transactionDepth > 0 && !in_array($lockName, self::$transactionHeldLocks, true)) {
            self::$transactionHeldLocks[] = $lockName;
        }
        return $lockName;
    }

    /**
     * Release advisory lock only if it was actually acquired.
     * Holds protection throughout outer transaction until actual commit/rollback.
     *
     * @param string|null $lockName
     */
    public function releaseLock(?string $lockName): void {
        if ($lockName === null || !isset(self::$heldLocks[$lockName])) {
            return;
        }

        // If an outer transaction is currently open, DO NOT release the lock!
        // The lock must be held continuously through the actual outer transaction commit/rollback.
        if (self::$transactionDepth > 0) {
            if (!in_array($lockName, self::$transactionHeldLocks, true)) {
                self::$transactionHeldLocks[] = $lockName;
            }
            return;
        }

        self::$heldLocks[$lockName]--;
        if (self::$heldLocks[$lockName] <= 0) {
            unset(self::$heldLocks[$lockName]);
            global $wpdb;
            $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        }
    }

    /**
     * Check if a student has an authoritative active entitlement for a product code.
     * Automatically handles FULL_CNM umbrella access.
     * Denies malformed limited records with NULL expiry.
     *
     * @param int                           $studentId
     * @param string                        $productCode
     * @param string|DateTimeInterface|null $at Datetime to evaluate at (default: now UTC)
     * @return bool
     */
    public function hasAccess(int $studentId, string $productCode, $at = null): bool {
        if ($studentId <= 0) {
            return false;
        }

        $product = strtolower(trim($productCode));
        if ($product === '') {
            return false;
        }

        // Return from in-memory cache if available (when checking against current time)
        if ($at === null && isset(self::$cache[$studentId][$product])) {
            return self::$cache[$studentId][$product];
        }

        global $wpdb;

        // Resolve evaluation timestamp (default to current MySQL UTC datetime)
        if ($at instanceof DateTimeInterface) {
            $evalTime = DateTimeImmutable::createFromInterface($at)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        } elseif (is_string($at) && !empty($at)) {
            $evalTime = $at;
        } else {
            $evalTime = current_time('mysql', 1);
        }

        // Check for specific product entitlement OR full_cnm entitlement
        // Malformed records where is_unlimited = 0 and expires_at is null are strictly denied.
        $sql = "SELECT id, product_code, status, starts_at, expires_at, is_unlimited 
                FROM {$this->tableEntitlements}
                WHERE student_id = %d 
                  AND product_code IN (%s, %s)
                  AND status = 'active'
                  AND starts_at <= %s
                  AND (is_unlimited = 1 OR (expires_at IS NOT NULL AND expires_at >= %s))
                LIMIT 1";

        $row = $wpdb->get_row($wpdb->prepare(
            $sql,
            $studentId,
            $product,
            AccessPolicy::PRODUCT_FULL_CNM,
            $evalTime,
            $evalTime
        ));

        $hasAccess = !empty($row);

        if ($at === null) {
            self::$cache[$studentId][$product] = $hasAccess;
        }

        return $hasAccess;
    }

    /**
     * Grant a product entitlement with idempotency, advisory locking, and audit logging.
     * Replaying the same grant identity will NOT reactivate revoked or suspended access.
     * Changed terms require an explicit amendEntitlement() operation.
     *
     * @param int    $studentId
     * @param string $productCode
     * @param array  $options
     * @return array The active entitlement record.
     */
    public function grantEntitlement(int $studentId, string $productCode, array $options = []): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Invalid student ID: {$studentId}");
        }

        $product = strtolower(trim($productCode));
        if ($product === '') {
            throw new InvalidArgumentException("Product code cannot be empty.");
        }

        if (!AccessPolicy::isRecognizedProduct($product)) {
            throw new InvalidArgumentException("Unrecognized product code: '{$product}'.");
        }

        global $wpdb;
        $now = current_time('mysql', 1);

        $source      = !empty($options['source']) ? sanitize_text_field($options['source']) : 'admin_grant';
        $referenceId = isset($options['reference_id']) ? sanitize_text_field($options['reference_id']) : '';
        $isUnlimited = !empty($options['is_unlimited']);
        $actorId     = isset($options['actor_id']) ? (int)$options['actor_id'] : get_current_user_id();
        $notes       = isset($options['notes']) ? sanitize_textarea_field($options['notes']) : null;
        $reason      = isset($options['reason']) ? sanitize_text_field($options['reason']) : 'Entitlement granted';

        $startsAt  = !empty($options['starts_at']) ? $this->normalizeDate($options['starts_at']) : null;
        $expiresAt = !empty($options['expires_at']) ? $this->normalizeDate($options['expires_at']) : null;

        // Unlimited access requires explicit is_unlimited=true; otherwise valid expiry is required
        if (!$isUnlimited) {
            if ($expiresAt === null) {
                throw new InvalidArgumentException("Limited entitlements require a valid expires_at later than starts_at. Explicit is_unlimited=true is required for unlimited access.");
            }
            if ($startsAt !== null && $expiresAt <= $startsAt) {
                throw new InvalidArgumentException("expires_at ({$expiresAt}) must be strictly later than starts_at ({$startsAt}).");
            }
        } else {
            $expiresAt = null;
        }

        $lockTimeout = isset($options['lock_timeout']) ? (int)$options['lock_timeout'] : 5;
        $acquiredLock = null;

        $this->assertCoordinatedTransactionState();

        try {
            $acquiredLock = $this->acquireLock($studentId, $lockTimeout);
            self::$affectedStudentIds[$studentId] = true;

            // Check for existing entitlement matching the unique composite key
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$this->tableEntitlements} 
                 WHERE student_id = %d AND product_code = %s AND source = %s AND reference_id = %s LIMIT 1",
                $studentId,
                $product,
                $source,
                $referenceId
            ), ARRAY_A);

            if ($existing) {
                // Replaying the same grant identity must NOT reactivate revoked or suspended access
                if ($existing['status'] === 'revoked' || $existing['status'] === 'suspended') {
                    throw new InvalidArgumentException("Entitlement for {$product} (source: {$source}, ref: {$referenceId}) is currently '{$existing['status']}'. Replaying the same grant identity cannot reactivate revoked/suspended access. Reinstatement requires an authorized, audited action.");
                }

                // Existing record is 'active'. Check for idempotent retry without changing terms
                // Omitted starts_at on retry preserves the existing record's starts_at
                $targetStartsAt = $startsAt ?: $existing['starts_at'];
                $targetExpiresAt = $expiresAt;
                $targetUnlimited = $isUnlimited ? 1 : 0;

                if ($existing['starts_at'] === $targetStartsAt
                    && $existing['expires_at'] === $targetExpiresAt
                    && (int)$existing['is_unlimited'] === $targetUnlimited) {
                    return $existing;
                }

                // Changed terms require an explicit amendment operation
                throw new InvalidArgumentException("Entitlement terms cannot be changed via grant retry. An explicit amendment operation is required.");
            }

            // Fresh insert: if startsAt was not explicitly provided, default to now
            if ($startsAt === null) {
                $startsAt = $now;
            }

            if (!$isUnlimited && $expiresAt <= $startsAt) {
                throw new InvalidArgumentException("expires_at ({$expiresAt}) must be strictly later than starts_at ({$startsAt}).");
            }

            $this->beginTransaction();
            try {
                $insertData = [
                    'student_id'   => $studentId,
                    'product_code' => $product,
                    'status'       => 'active',
                    'starts_at'    => $startsAt,
                    'expires_at'   => $expiresAt,
                    'is_unlimited' => $isUnlimited ? 1 : 0,
                    'source'       => $source,
                    'reference_id' => $referenceId,
                    'granted_by'   => $actorId,
                    'revoked_by'   => null,
                    'revoked_at'   => null,
                    'notes'        => $notes,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];

                $res = $wpdb->insert($this->tableEntitlements, $insertData);
                if ($res === false || !empty($wpdb->last_error)) {
                    if (strpos($wpdb->last_error, 'Duplicate entry') !== false) {
                        $wpdb->last_error = '';
                        $existing = $wpdb->get_row($wpdb->prepare(
                            "SELECT * FROM {$this->tableEntitlements} 
                             WHERE student_id = %d AND product_code = %s AND source = %s AND reference_id = %s LIMIT 1",
                            $studentId,
                            $product,
                            $source,
                            $referenceId
                        ), ARRAY_A);
                        if ($existing) {
                            $this->commitTransaction();
                            $this->clearCache($studentId);
                            return $existing;
                        }
                    }
                    throw new Exception("Database insert failed for entitlement: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }

                $insertId = (int)$wpdb->insert_id;
                if ($insertId <= 0) {
                    throw new Exception("Entitlement insert reported invalid record ID (0).");
                }

                $this->logAudit($insertId, $studentId, $product, 'grant', $actorId, null, json_encode($insertData), $reason);

                $this->commitTransaction();

                // Re-fetch persisted row directly from disk to return authoritative persisted state
                $persisted = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tableEntitlements} WHERE id = %d", $insertId), ARRAY_A);
                if (!$persisted || (int)$persisted['id'] <= 0) {
                    throw new Exception("Failed to retrieve persisted entitlement row.");
                }

                $this->clearCache($studentId);
                return $persisted;
            } catch (\Throwable $e) {
                $this->rollbackTransaction();
                throw $e;
            }
        } finally {
            $this->releaseLock($acquiredLock);
        }
    }

    /**
     * Authoritative, audited reinstatement of a revoked or suspended entitlement.
     *
     * @param int    $studentId
     * @param string $productCode
     * @param int    $actorId
     * @param string $reason
     * @param array  $filter Optional filter: ['source' => ..., 'reference_id' => ...]
     * @return array The reinstated entitlement record.
     */
    public function reinstateEntitlement(int $studentId, string $productCode, int $actorId, string $reason, array $filter = []): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Invalid student ID: {$studentId}");
        }
        if ($actorId <= 0) {
            throw new InvalidArgumentException("Reinstatement requires an authorized actor ID.");
        }
        if (empty(trim($reason))) {
            throw new InvalidArgumentException("Reinstatement requires an audited reason.");
        }

        $product = strtolower(trim($productCode));
        if (!AccessPolicy::isRecognizedProduct($product)) {
            throw new InvalidArgumentException("Unrecognized product code: '{$product}'.");
        }

        global $wpdb;
        $now = current_time('mysql', 1);

        $sql = "SELECT * FROM {$this->tableEntitlements} WHERE student_id = %d AND product_code = %s AND status IN ('revoked', 'suspended')";
        $params = [$studentId, $product];

        if (!empty($filter['source'])) {
            $sql .= " AND source = %s";
            $params[] = sanitize_text_field($filter['source']);
        }
        if (isset($filter['reference_id']) && $filter['reference_id'] !== '') {
            $sql .= " AND reference_id = %s";
            $params[] = sanitize_text_field($filter['reference_id']);
        }
        $sql .= " ORDER BY id DESC LIMIT 1";

        $lockTimeout = isset($filter['lock_timeout']) ? (int)$filter['lock_timeout'] : 5;
        $acquiredLock = null;

        $this->assertCoordinatedTransactionState();

        try {
            $acquiredLock = $this->acquireLock($studentId, $lockTimeout);
            self::$affectedStudentIds[$studentId] = true;

            $this->beginTransaction();
            try {
                $existing = $wpdb->get_row($wpdb->prepare($sql, ...$params), ARRAY_A);
                if (!$existing) {
                    throw new InvalidArgumentException("No revoked or suspended entitlement found to reinstate for student {$studentId} and product {$product}.");
                }

                $previousStateJson = json_encode($existing);
                $updateData = [
                    'status'     => 'active',
                    'revoked_by' => null,
                    'revoked_at' => null,
                    'updated_at' => $now,
                ];

                $updRes = $wpdb->update($this->tableEntitlements, $updateData, ['id' => $existing['id']]);
                if ($updRes === false || !empty($wpdb->last_error)) {
                    throw new Exception("Database update failed during reinstatement: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }

                $newState = array_merge($existing, $updateData);
                $this->logAudit((int)$existing['id'], $studentId, $product, 'reinstate', $actorId, $previousStateJson, json_encode($newState), $reason);

                $this->commitTransaction();

                $persisted = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tableEntitlements} WHERE id = %d", (int)$existing['id']), ARRAY_A);
                $this->clearCache($studentId);
                return $persisted ?: $newState;
            } catch (\Throwable $e) {
                $this->rollbackTransaction();
                throw $e;
            }
        } finally {
            $this->releaseLock($acquiredLock);
        }
    }

    /**
     * Explicit amendment operation to modify terms (expiry, starts_at, duration) of an active entitlement.
     *
     * @param int    $studentId
     * @param string $productCode
     * @param array  $terms
     * @param int    $actorId
     * @param string $reason
     * @param array  $filter Optional filter: ['source' => ..., 'reference_id' => ...]
     * @return array The amended entitlement record.
     */
    public function amendEntitlement(int $studentId, string $productCode, array $terms, int $actorId, string $reason, array $filter = []): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException("Invalid student ID: {$studentId}");
        }
        if ($actorId <= 0) {
            throw new InvalidArgumentException("Amendment requires an authorized actor ID.");
        }
        if (empty(trim($reason))) {
            throw new InvalidArgumentException("Amendment requires an audited reason.");
        }

        $product = strtolower(trim($productCode));
        if (!AccessPolicy::isRecognizedProduct($product)) {
            throw new InvalidArgumentException("Unrecognized product code: '{$product}'.");
        }

        global $wpdb;
        $now = current_time('mysql', 1);

        $sql = "SELECT * FROM {$this->tableEntitlements} WHERE student_id = %d AND product_code = %s AND status = 'active'";
        $params = [$studentId, $product];

        if (!empty($filter['source'])) {
            $sql .= " AND source = %s";
            $params[] = sanitize_text_field($filter['source']);
        }
        if (isset($filter['reference_id']) && $filter['reference_id'] !== '') {
            $sql .= " AND reference_id = %s";
            $params[] = sanitize_text_field($filter['reference_id']);
        }
        $sql .= " ORDER BY id DESC LIMIT 1";

        $lockTimeout = isset($filter['lock_timeout']) ? (int)$filter['lock_timeout'] : 5;
        $acquiredLock = null;

        $this->assertCoordinatedTransactionState();

        try {
            $acquiredLock = $this->acquireLock($studentId, $lockTimeout);
            self::$affectedStudentIds[$studentId] = true;

            $this->beginTransaction();
            try {
                $existing = $wpdb->get_row($wpdb->prepare($sql, ...$params), ARRAY_A);
                if (!$existing) {
                    throw new InvalidArgumentException("No active entitlement found to amend for student {$studentId} and product {$product}.");
                }

                $isUnlimited = isset($terms['is_unlimited']) ? (int)(bool)$terms['is_unlimited'] : (int)$existing['is_unlimited'];
                $startsAt = isset($terms['starts_at']) ? $this->normalizeDate($terms['starts_at']) : $existing['starts_at'];
                $expiresAt = array_key_exists('expires_at', $terms) ? ($terms['expires_at'] ? $this->normalizeDate($terms['expires_at']) : null) : $existing['expires_at'];

                if (!$isUnlimited) {
                    if ($expiresAt === null) {
                        throw new InvalidArgumentException("Limited entitlements require a valid expires_at later than starts_at.");
                    }
                    if ($expiresAt <= $startsAt) {
                        throw new InvalidArgumentException("expires_at ({$expiresAt}) must be strictly later than starts_at ({$startsAt}).");
                    }
                } else {
                    $expiresAt = null;
                }

                $previousStateJson = json_encode($existing);
                $updateData = [
                    'starts_at'    => $startsAt,
                    'expires_at'   => $expiresAt,
                    'is_unlimited' => $isUnlimited,
                    'notes'        => isset($terms['notes']) ? sanitize_textarea_field($terms['notes']) : $existing['notes'],
                    'updated_at'   => $now,
                ];

                $updRes = $wpdb->update($this->tableEntitlements, $updateData, ['id' => $existing['id']]);
                if ($updRes === false || !empty($wpdb->last_error)) {
                    throw new Exception("Database update failed during amendment: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }

                $newState = array_merge($existing, $updateData);
                $this->logAudit((int)$existing['id'], $studentId, $product, 'amend', $actorId, $previousStateJson, json_encode($newState), $reason);

                $this->commitTransaction();

                $persisted = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tableEntitlements} WHERE id = %d", (int)$existing['id']), ARRAY_A);
                $this->clearCache($studentId);
                return $persisted ?: $newState;
            } catch (\Throwable $e) {
                $this->rollbackTransaction();
                throw $e;
            }
        } finally {
            $this->releaseLock($acquiredLock);
        }
    }

    /**
     * Revoke active or suspended entitlement(s).
     * Supports targeting a specific source and reference_id via $filter.
     * When $productCode is '*', revokes all active entitlements for the student.
     *
     * @param int    $studentId
     * @param string $productCode Specific product code or '*' for all products.
     * @param int    $actorId
     * @param string $reason
     * @param array  $filter Optional filter: ['source' => ..., 'reference_id' => ...]
     * @return bool
     */
    public function revokeEntitlement(int $studentId, string $productCode, int $actorId = 0, string $reason = '', array $filter = []): bool {
        if ($studentId <= 0) {
            return false;
        }

        global $wpdb;
        $product = strtolower(trim($productCode));
        $now = current_time('mysql', 1);

        $sql = "SELECT * FROM {$this->tableEntitlements} WHERE student_id = %d AND status != 'revoked'";
        $params = [$studentId];

        if ($product !== '*') {
            $sql .= " AND product_code = %s";
            $params[] = $product;
        }

        if (!empty($filter['source'])) {
            $sql .= " AND source = %s";
            $params[] = sanitize_text_field($filter['source']);
        }

        if (isset($filter['reference_id']) && $filter['reference_id'] !== '') {
            $sql .= " AND reference_id = %s";
            $params[] = sanitize_text_field($filter['reference_id']);
        }

        $lockTimeout = isset($filter['lock_timeout']) ? (int)$filter['lock_timeout'] : 5;
        $acquiredLock = null;

        $this->assertCoordinatedTransactionState();

        try {
            $acquiredLock = $this->acquireLock($studentId, $lockTimeout);
            self::$affectedStudentIds[$studentId] = true;

            $existing = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

            if (empty($existing)) {
                return false;
            }

            $this->beginTransaction();
            try {
                foreach ($existing as $row) {
                    $previousStateJson = json_encode($row);
                    $updateData = [
                        'status'     => 'revoked',
                        'revoked_by' => $actorId ?: get_current_user_id(),
                        'revoked_at' => $now,
                        'updated_at' => $now,
                    ];

                    $updRes = $wpdb->update($this->tableEntitlements, $updateData, ['id' => $row['id']]);
                    if ($updRes === false || !empty($wpdb->last_error)) {
                        throw new Exception("Database update failed during revoke: " . ($wpdb->last_error ?: 'Unknown DB error'));
                    }

                    $newState = array_merge($row, $updateData);

                    $this->logAudit(
                        (int)$row['id'],
                        $studentId,
                        $row['product_code'],
                        'revoke',
                        $actorId ?: get_current_user_id(),
                        $previousStateJson,
                        json_encode($newState),
                        $reason ?: 'Entitlement revoked'
                    );
                }

                $this->commitTransaction();
                $this->clearCache($studentId);
                return true;
            } catch (\Throwable $e) {
                $this->rollbackTransaction();
                throw $e;
            }
        } finally {
            $this->releaseLock($acquiredLock);
        }
    }

    /**
     * Suspend an active entitlement.
     *
     * @param int    $studentId
     * @param string $productCode
     * @param int    $actorId
     * @param string $reason
     * @return bool
     */
    public function suspendEntitlement(int $studentId, string $productCode, int $actorId = 0, string $reason = '', array $options = []): bool {
        if ($studentId <= 0) {
            return false;
        }

        global $wpdb;
        $product = strtolower(trim($productCode));
        $now = current_time('mysql', 1);

        $lockTimeout = isset($options['lock_timeout']) ? (int)$options['lock_timeout'] : 5;
        $acquiredLock = null;

        $this->assertCoordinatedTransactionState();

        try {
            $acquiredLock = $this->acquireLock($studentId, $lockTimeout);
            self::$affectedStudentIds[$studentId] = true;

            $existing = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$this->tableEntitlements} 
                 WHERE student_id = %d AND product_code = %s AND status = 'active'",
                $studentId,
                $product
            ), ARRAY_A);

            if (empty($existing)) {
                return false;
            }

            $this->beginTransaction();
            try {
                foreach ($existing as $row) {
                    $previousStateJson = json_encode($row);
                    $updateData = [
                        'status'     => 'suspended',
                        'updated_at' => $now,
                    ];

                    $updRes = $wpdb->update($this->tableEntitlements, $updateData, ['id' => $row['id']]);
                    if ($updRes === false || !empty($wpdb->last_error)) {
                        throw new Exception("Database update failed during suspend: " . ($wpdb->last_error ?: 'Unknown DB error'));
                    }

                    $newState = array_merge($row, $updateData);

                    $this->logAudit(
                        (int)$row['id'],
                        $studentId,
                        $product,
                        'suspend',
                        $actorId ?: get_current_user_id(),
                        $previousStateJson,
                        json_encode($newState),
                        $reason ?: 'Entitlement suspended'
                    );
                }

                $this->commitTransaction();
                $this->clearCache($studentId);
                return true;
            } catch (\Throwable $e) {
                $this->rollbackTransaction();
                throw $e;
            }
        } finally {
            $this->releaseLock($acquiredLock);
        }
    }

    /**
     * Retrieve all entitlements for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getStudentEntitlements(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->tableEntitlements} WHERE student_id = %d ORDER BY id ASC",
            $studentId
        ), ARRAY_A) ?: [];
    }

    /**
     * Alias for getStudentEntitlements.
     *
     * @param int $studentId
     * @return array
     */
    public function getEntitlements(int $studentId): array {
        return $this->getStudentEntitlements($studentId);
    }

    /**
     * Retrieve audit log entries for inspection or verification.
     *
     * @param int $studentId
     * @param int $entitlementId
     * @param int $limit
     * @return array
     */
    public function getAuditLogs(int $studentId = 0, int $entitlementId = 0, int $limit = 100): array {
        global $wpdb;
        $clauses = [];
        $params  = [];

        if ($studentId > 0) {
            $clauses[] = 'student_id = %d';
            $params[]  = $studentId;
        }
        if ($entitlementId > 0) {
            $clauses[] = 'entitlement_id = %d';
            $params[]  = $entitlementId;
        }

        $where = !empty($clauses) ? 'WHERE ' . implode(' AND ', $clauses) : '';
        $params[] = max(1, min($limit, 500));

        $sql = "SELECT * FROM {$this->tableAuditLog} {$where} ORDER BY id DESC LIMIT %d";
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    }

    /**
     * Clear the in-memory request cache for one student or all students,
     * and evict associated dashboard transient caches.
     *
     * @param int|null $studentId
     * @return void
     */
    public function clearCache(?int $studentId = null): void {
        if ($studentId !== null) {
            unset(self::$cache[$studentId]);
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete("dashboard:{$studentId}", 'cnm_dashboard');
            }
        } else {
            self::$cache = [];
            if (function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }
        }
    }

    /**
     * Write an immutable audit log entry.
     *
     * @param int         $entitlementId
     * @param int         $studentId
     * @param string      $productCode
     * @param string      $action
     * @param int         $actorId
     * @param string|null $previousState
     * @param string      $newState
     * @param string|null $reason
     * @return void
     */
    protected function logAudit(
        int $entitlementId,
        int $studentId,
        string $productCode,
        string $action,
        int $actorId,
        ?string $previousState,
        string $newState,
        ?string $reason
    ): void {
        global $wpdb;
        $res = $wpdb->insert($this->tableAuditLog, [
            'entitlement_id' => $entitlementId,
            'student_id'     => $studentId,
            'product_code'   => $productCode,
            'action'         => $action,
            'actor_id'       => $actorId,
            'previous_state' => $previousState,
            'new_state'      => $newState,
            'reason'         => $reason,
            'created_at'     => current_time('mysql', 1),
        ]);

        if ($res === false || !empty($wpdb->last_error)) {
            throw new Exception("Entitlement audit write failed: " . ($wpdb->last_error ?: 'Unknown DB error'));
        }
    }

    /**
     * Helper to normalize dates to MySQL UTC DATETIME format.
     * Rejects invalid date inputs strictly without replacing them with now.
     *
     * @param mixed $val
     * @return string
     */
    protected function normalizeDate($val): string {
        if ($val instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($val)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        }

        $str = trim((string)$val);
        if ($str === '') {
            throw new InvalidArgumentException("Date value cannot be empty.");
        }

        $ts = strtotime($str);
        if ($ts === false) {
            throw new InvalidArgumentException("Invalid date format: '{$str}'.");
        }

        return gmdate('Y-m-d H:i:s', $ts);
    }
}
