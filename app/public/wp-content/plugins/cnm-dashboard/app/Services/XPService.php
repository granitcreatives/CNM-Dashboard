<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\CacheInterface;

/**
 * Service managing persistent student XP allocations, transaction auditing, and caching.
 * Ensures concurrent distinct-action safety via atomic SQL increments and transaction-coordinated cache updates.
 */
class XPService {
    protected $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Idempotently award XP points to a student.
     * Uses atomic SQL increment on usermeta to prevent lost updates under parallel concurrency,
     * and coordinates with RuntimeEngine to defer cache publication until outer commit.
     *
     * @param int    $studentId
     * @param int    $amount
     * @param string $sourceType
     * @param string $sourceId
     * @return bool True if successfully awarded; false if already awarded (duplicate transaction)
     * @throws \Exception
     */
    public function awardXP(int $studentId, int $amount, string $sourceType, string $sourceId): bool {
        if ($studentId <= 0 || $amount <= 0 || empty($sourceType) || empty($sourceId)) {
            return false;
        }

        $table = $this->wpdb->prefix . 'cnm_xp_transactions';

        // Check if transaction already exists first to handle custom error suppression in WPDB
        $exists = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT transaction_id FROM {$table} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
            $studentId, $sourceType, $sourceId
        ));

        if ($exists) {
            return false;
        }

        // Insert new XP log record
        $inserted = $this->wpdb->insert($table, [
            'student_id'  => $studentId,
            'source_type' => $sourceType,
            'source_id'   => $sourceId,
            'xp_amount'   => $amount,
            'earned_at'   => current_time('mysql')
        ]);

        if ($inserted === false || !empty($this->wpdb->last_error)) {
            throw new \Exception("XP allocation database write failure: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        // 1. Attempt atomic SQL increment directly on MySQL row using CURRENT READ
        $injectUnlocked = function_exists('apply_filters') ? apply_filters('cnm_test_inject_xp_update_failure', null, 'unlocked') : null;
        if ($injectUnlocked instanceof \Throwable) {
            throw $injectUnlocked;
        }

        $updRes = $this->wpdb->query($this->wpdb->prepare(
            "UPDATE {$this->wpdb->usermeta} SET meta_value = CAST(meta_value AS UNSIGNED) + %d WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
            $amount,
            $studentId
        ));

        // Distinguish SQL failure from zero affected rows
        if ($updRes === false || !empty($this->wpdb->last_error)) {
            throw new \Exception("XP allocation database UPDATE failure: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        if ($updRes > 0) {
            // Updated existing record successfully
        } else {
            // First-time allocation when cnm_total_xp is absent (zero affected rows):
            // Serialize initialization via advisory lock so concurrent fresh allocations do not insert duplicate rows or lose updates.
            $lockName = "cnm_xp_meta_init_{$studentId}";
            $lockAcquired = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockName));
            if ($lockAcquired !== 1) {
                throw new \Exception("Timeout acquiring XP initialization lock for student {$studentId}.");
            }

            try {
                // Re-attempt atomic UPDATE under lock (CURRENT READ will find row committed by concurrent worker):
                $injectLocked = function_exists('apply_filters') ? apply_filters('cnm_test_inject_xp_update_failure', null, 'locked') : null;
                if ($injectLocked instanceof \Throwable) {
                    throw $injectLocked;
                }

                $updResLocked = $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE {$this->wpdb->usermeta} SET meta_value = CAST(meta_value AS UNSIGNED) + %d WHERE user_id = %d AND meta_key = 'cnm_total_xp'",
                    $amount,
                    $studentId
                ));

                // Distinguish SQL failure from zero affected rows under lock
                if ($updResLocked === false || !empty($this->wpdb->last_error)) {
                    throw new \Exception("XP allocation database locked UPDATE failure: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }

                if ($updResLocked > 0) {
                    // Row was committed by concurrent worker while waiting for lock; updated atomically!
                } else {
                    // Successful update reports absence (exactly 0 affected rows) under initialization lock: insert initial metadata
                    $insertMetaRes = $this->wpdb->insert($this->wpdb->usermeta, [
                        'user_id'    => $studentId,
                        'meta_key'   => 'cnm_total_xp',
                        'meta_value' => (string) $amount,
                    ]);
                    if ($insertMetaRes === false || !empty($this->wpdb->last_error)) {
                        throw new \Exception("Failed to insert initial total XP in usermeta: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                    }
                }
            } finally {
                // If inside a coordinated transaction, defer lock release until commit/rollback
                // to guarantee the newly inserted row is visible to waiting processes.
                $hasCoordinatedTxn = false;
                if (class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() > 0) {
                    $hasCoordinatedTxn = true;
                    \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback(function() use ($lockName) {
                        global $wpdb;
                        $wpdb->query($wpdb->prepare("DO RELEASE_LOCK(%s)", $lockName));
                    });
                    \CNM\Dashboard\Services\RuntimeEngine::registerPostRollbackCallback(function() use ($lockName) {
                        global $wpdb;
                        $wpdb->query($wpdb->prepare("DO RELEASE_LOCK(%s)", $lockName));
                    });
                } elseif (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0) {
                    $hasCoordinatedTxn = true;
                    \CNM\Dashboard\Database\EntitlementRepository::registerPostCommitCallback(function() use ($lockName) {
                        global $wpdb;
                        $wpdb->query($wpdb->prepare("DO RELEASE_LOCK(%s)", $lockName));
                    });
                    \CNM\Dashboard\Database\EntitlementRepository::registerPostRollbackCallback(function() use ($lockName) {
                        global $wpdb;
                        $wpdb->query($wpdb->prepare("DO RELEASE_LOCK(%s)", $lockName));
                    });
                }
                if (!$hasCoordinatedTxn) {
                    $this->wpdb->query($this->wpdb->prepare("DO RELEASE_LOCK(%s)", $lockName));
                }
            }
        }

        // Invalidate cache: defer to outer commit if inside coordinated transaction
        $invalidateCb = function() use ($studentId) {
            if (function_exists('clean_user_cache')) {
                clean_user_cache($studentId);
            }
            $this->clearTransientCache($studentId);
        };

        if (class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() > 0) {
            \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback($invalidateCb);
        } else {
            $invalidateCb();
        }

        return true;
    }

    /**
     * Retrieve a student's total lifetime XP points.
     * Synchronizes memory cache from database to guarantee accuracy under multi-process concurrency.
     *
     * @param int $studentId
     * @return int
     */
    public function getTotalXP(int $studentId): int {
        if ($studentId <= 0) {
            return 0;
        }
        if (function_exists('clean_user_cache')) {
            clean_user_cache($studentId);
        }
        return (int) get_user_meta($studentId, 'cnm_total_xp', true);
    }

    /**
     * Clear transient cache entries for a student.
     *
     * @param int $studentId
     */
    protected function clearTransientCache(int $studentId): void {
        $cache = function_exists('cnm_app') ? cnm_app(CacheInterface::class) : null;
        if ($cache) {
            $cache->delete("dashboard:{$studentId}");
            $cache->delete("xp:{$studentId}");
        }
    }

    /**
     * Force rebuild the cached user meta value by summing transaction logs (idempotency check).
     *
     * @param int $studentId
     * @return int
     */
    public function rebuildTotalXP(int $studentId): int {
        if ($studentId <= 0) {
            return 0;
        }
        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        $total = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(SUM(xp_amount), 0) FROM {$table} WHERE student_id = %d",
            $studentId
        ));

        update_user_meta($studentId, 'cnm_total_xp', $total);
        if (function_exists('clean_user_cache')) {
            clean_user_cache($studentId);
        }
        $this->clearTransientCache($studentId);

        return $total;
    }

    /**
     * Reconcile and invalidate cached XP totals after an aborted/rolled-back transaction.
     *
     * @param int $studentId
     * @return int Authoritative database total
     */
    public function reconcileAfterRollback(int $studentId): int {
        return $this->rebuildTotalXP($studentId);
    }

    protected ?string $consumedReversalCheckpointKey = null;

    /**
     * Trigger simulated XP failure checkpoint if armed via WordPress option.
     */
    protected function triggerReversalFaultCheckpointIfArmed(int $studentId, string $checkpoint): void
    {
        $optKey = 'cnm_xp_fail_checkpoint_' . $studentId;
        $armed = function_exists('get_option') ? get_option($optKey) : null;
        if (!is_array($armed) || empty($armed['checkpoint']) || (string) $armed['checkpoint'] !== $checkpoint) {
            return;
        }
        $consume = !array_key_exists('consume', $armed) || !empty($armed['consume']);
        if ($consume && function_exists('delete_option')) {
            $this->consumedReversalCheckpointKey = $optKey;
            delete_option($optKey);
        }
        throw new \RuntimeException(
            (string) ($armed['message'] ?? "Simulated XP database failure at checkpoint '{$checkpoint}'."),
            503
        );
    }

    /**
     * Atomically and idempotently reverse a previously awarded XP transaction.
     *
     * Invariants enforced:
     * - Serialized under per-student/action advisory lock `cnm_xp_rev_{studentId}_{sourceHash}`.
     * - Returns existing reversal idempotently if already reversed (zero duplicate rows or double deductions).
     * - Coordinates with active transactions (EntitlementRepository or SAVEPOINT), or manages atomic transaction.
     * - Updates original award `is_reversed = 1` and inserts linked negative ledger row together atomically.
     * - Rebuilds/reconciles cached total XP strictly AFTER successful commit.
     * - Rolls back completely on intermediate failure or connection drop, keeping metadata and ledger in agreement.
     *
     * @param int $studentId
     * @param string $sourceType
     * @param string $sourceId
     * @param string $reason
     * @return array<string, mixed>
     */
    public function reverseTransaction(int $studentId, string $sourceType, string $sourceId, string $reason = 'Reward reversed after source correction'): array {
        if ($studentId <= 0 || trim($sourceType) === '' || trim($sourceId) === '') {
            return [
                'reversed'          => false,
                'already_reversed'  => false,
                'original_id'       => null,
                'reversal_id'       => null,
                'total_xp'          => $this->getTotalXP($studentId),
            ];
        }

        // Reject raw uncoordinated external transaction before any mutation
        $isRawExternal = (class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && method_exists(\CNM\Dashboard\Services\RuntimeEngine::class, 'isRawExternalTransactionActive'))
            ? \CNM\Dashboard\Services\RuntimeEngine::isRawExternalTransactionActive()
            : false;
        if ($isRawExternal) {
            throw new \RuntimeException('Raw external database transaction detected. Mutations must use a supported transaction coordinator (RuntimeEngine or EntitlementRepository).', 503);
        }

        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        $lockKey = $sourceType . ':' . $sourceId;
        $lockName = "cnm_xp_rev_{$studentId}_" . substr(hash('sha256', $lockKey), 0, 24);

        $this->wpdb->last_error = '';
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName));
        if (!empty($this->wpdb->last_error) || (int) $acquired !== 1) {
            throw new \RuntimeException('Could not acquire XP reversal lock. Please retry.', 503);
        }

        $lockHeldByOuterCallback = false;

        try {
            $revSourceType = $sourceType . '_reversal';

            // Coordinate transaction ownership upfront
            $entDepth = (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && method_exists(\CNM\Dashboard\Database\EntitlementRepository::class, 'getTransactionDepth'))
                ? \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth()
                : 0;
            $rtDepth = (class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && method_exists(\CNM\Dashboard\Services\RuntimeEngine::class, 'getTransactionDepth'))
                ? \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth()
                : 0;

            $hasOuterTx = ($entDepth > 0 || $rtDepth > 0);

            // 1. Check if reversal already exists under the lock (authoritative single reversal)
            $this->wpdb->last_error = '';
            $existingReversal = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
                $studentId,
                $revSourceType,
                $sourceId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Failed to query existing XP reversal: ' . $this->wpdb->last_error, 503);
            }

            if ($existingReversal) {
                $origId = isset($existingReversal['reverses_transaction_id']) ? (int) $existingReversal['reverses_transaction_id'] : null;
                $revAmount = (int) ($existingReversal['xp_amount'] ?? 0);
                $revId = (int) $existingReversal['transaction_id'];

                if ($hasOuterTx) {
                    $lockHeldByOuterCallback = true;
                    $deferredLockName = $lockName;
                    $deferredStudentId = $studentId;

                    $postCommitCb = function () use ($deferredStudentId, $deferredLockName): void {
                        global $wpdb;
                        $this->rebuildTotalXP($deferredStudentId);
                        $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $deferredLockName));
                    };
                    $postRollbackCb = function () use ($deferredStudentId, $deferredLockName): void {
                        global $wpdb;
                        $this->reconcileAfterRollback($deferredStudentId);
                        $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $deferredLockName));
                    };

                    if ($rtDepth > 0 && class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && method_exists(\CNM\Dashboard\Services\RuntimeEngine::class, 'registerPostCommitCallback')) {
                        \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback($postCommitCb);
                        \CNM\Dashboard\Services\RuntimeEngine::registerPostRollbackCallback($postRollbackCb);
                    } elseif (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && method_exists(\CNM\Dashboard\Database\EntitlementRepository::class, 'registerPostCommitCallback')) {
                        \CNM\Dashboard\Database\EntitlementRepository::registerPostCommitCallback($postCommitCb);
                        \CNM\Dashboard\Database\EntitlementRepository::registerPostRollbackCallback($postRollbackCb);
                    }

                    $currentXp = $this->getTotalXP($studentId);

                    return [
                        'reversed'             => true,
                        'already_reversed'     => true,
                        'original_id'          => $origId,
                        'reversal_id'          => $revId,
                        'reversal_amount'      => $revAmount,
                        'total_xp'             => $currentXp,
                        'net_xp'               => $currentXp,
                        'in_outer_transaction' => true,
                    ];
                }

                $rebuilt = $this->rebuildTotalXP($studentId);
                return [
                    'reversed'          => true,
                    'already_reversed'  => true,
                    'original_id'       => $origId,
                    'reversal_id'       => $revId,
                    'reversal_amount'   => $revAmount,
                    'total_xp'          => $rebuilt,
                    'net_xp'            => $rebuilt,
                ];
            }

            // 2. Fetch original transaction
            $this->wpdb->last_error = '';
            $original = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
                $studentId,
                $sourceType,
                $sourceId
            ), ARRAY_A);
            if (!empty($this->wpdb->last_error)) {
                throw new \RuntimeException('Failed to query original XP transaction: ' . $this->wpdb->last_error, 503);
            }

            if (!$original || (int) ($original['xp_amount'] ?? 0) <= 0) {
                return [
                    'reversed'          => false,
                    'already_reversed'  => false,
                    'original_id'       => null,
                    'reversal_id'       => null,
                    'total_xp'          => $this->getTotalXP($studentId),
                ];
            }

            $origId = (int) $original['transaction_id'];
            $origAmount = (int) $original['xp_amount'];
            $now = function_exists('current_time') ? current_time('mysql') : date('Y-m-d H:i:s');
            $cleanReason = sanitize_text_field($reason);

            // 3. Coordinate transaction ownership
            $savepoint = null;

            if ($hasOuterTx) {
                $savepoint = 'cnm_xp_sp_' . wp_rand(10000, 99999);
                $this->wpdb->last_error = '';
                $spRes = $this->wpdb->query("SAVEPOINT {$savepoint}");
                if ($spRes === false || !empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Failed to create savepoint for XP reversal: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
                }
            } else {
                $this->wpdb->last_error = '';
                $stRes = $this->wpdb->query('START TRANSACTION');
                if ($stRes === false || !empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Failed to start transaction for XP reversal: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
                }
            }

            try {
                $this->triggerReversalFaultCheckpointIfArmed($studentId, 'xp_reversal_before_update');

                $cols = $this->wpdb->get_col("DESCRIBE {$table}") ?: [];
                if (in_array('is_reversed', $cols, true)) {
                    $this->wpdb->last_error = '';
                    $upd = $this->wpdb->update(
                        $table,
                        [
                            'is_reversed'     => 1,
                            'reversed_at'     => $now,
                            'reversal_reason' => $cleanReason,
                        ],
                        ['transaction_id' => $origId]
                    );
                    if ($upd === false || !empty($this->wpdb->last_error)) {
                        throw new \RuntimeException('Failed to mark original XP transaction as reversed: ' . ($this->wpdb->last_error ?: 'Unknown DB error'));
                    }
                }

                $this->triggerReversalFaultCheckpointIfArmed($studentId, 'xp_reversal_between_writes');

                $insertData = [
                    'student_id'  => $studentId,
                    'source_type' => $revSourceType,
                    'source_id'   => $sourceId,
                    'xp_amount'   => -$origAmount,
                    'earned_at'   => $now,
                ];
                if (in_array('reverses_transaction_id', $cols, true)) {
                    $insertData['reverses_transaction_id'] = $origId;
                }
                if (in_array('reversal_reason', $cols, true)) {
                    $insertData['reversal_reason'] = $cleanReason;
                }

                $this->wpdb->last_error = '';
                $ins = $this->wpdb->insert($table, $insertData);
                if ($ins === false || !empty($this->wpdb->last_error) || (int) $this->wpdb->insert_id <= 0) {
                    throw new \RuntimeException('Failed to persist XP reversal transaction: ' . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }
                $revId = (int) $this->wpdb->insert_id;

                if ($hasOuterTx) {
                    $this->wpdb->last_error = '';
                    $relRes = $this->wpdb->query("RELEASE SAVEPOINT {$savepoint}");
                    if ($relRes === false || !empty($this->wpdb->last_error)) {
                        throw new \RuntimeException('Failed to release savepoint for XP reversal: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
                    }

                    // Under outer transaction: DEFER total XP rebuild and advisory lock release until outer commit
                    $lockHeldByOuterCallback = true;
                    $deferredLockName = $lockName;
                    $deferredStudentId = $studentId;

                    $postCommitCb = function () use ($deferredStudentId, $deferredLockName): void {
                        global $wpdb;
                        $this->rebuildTotalXP($deferredStudentId);
                        $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $deferredLockName));
                    };
                    $postRollbackCb = function () use ($deferredStudentId, $deferredLockName): void {
                        global $wpdb;
                        $this->reconcileAfterRollback($deferredStudentId);
                        $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $deferredLockName));
                    };

                    if ($rtDepth > 0 && class_exists(\CNM\Dashboard\Services\RuntimeEngine::class) && method_exists(\CNM\Dashboard\Services\RuntimeEngine::class, 'registerPostCommitCallback')) {
                        \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback($postCommitCb);
                        \CNM\Dashboard\Services\RuntimeEngine::registerPostRollbackCallback($postRollbackCb);
                    } elseif (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && method_exists(\CNM\Dashboard\Database\EntitlementRepository::class, 'registerPostCommitCallback')) {
                        \CNM\Dashboard\Database\EntitlementRepository::registerPostCommitCallback($postCommitCb);
                        \CNM\Dashboard\Database\EntitlementRepository::registerPostRollbackCallback($postRollbackCb);
                    }

                    $currentXp = $this->getTotalXP($studentId);
                    $projectedXp = max(0, $currentXp - $origAmount);

                    return [
                        'reversed'             => true,
                        'already_reversed'     => false,
                        'original_id'          => $origId,
                        'reversal_id'          => $revId,
                        'reversal_amount'      => -$origAmount,
                        'total_xp'             => $projectedXp,
                        'net_xp'               => $projectedXp,
                        'in_outer_transaction' => true,
                    ];
                }

                $this->wpdb->last_error = '';
                $comRes = $this->wpdb->query('COMMIT');
                if ($comRes === false || !empty($this->wpdb->last_error)) {
                    throw new \RuntimeException('Failed to commit XP reversal transaction: ' . ($this->wpdb->last_error ?: 'Unknown DB error'), 503);
                }
            } catch (\Throwable $e) {
                if ($hasOuterTx) {
                    $this->wpdb->query("ROLLBACK TO SAVEPOINT {$savepoint}");
                } else {
                    $this->wpdb->query('ROLLBACK');
                }
                $lockHeldByOuterCallback = false;
                if ($this->consumedReversalCheckpointKey !== null && function_exists('delete_option')) {
                    delete_option($this->consumedReversalCheckpointKey);
                    $this->consumedReversalCheckpointKey = null;
                }
                throw $e;
            }

            // Update/reconcile cached XP strictly AFTER standalone commit
            $rebuilt = $this->rebuildTotalXP($studentId);

            return [
                'reversed'          => true,
                'already_reversed'  => false,
                'original_id'       => $origId,
                'reversal_id'       => $revId,
                'reversal_amount'   => -$origAmount,
                'total_xp'          => $rebuilt,
                'net_xp'            => $rebuilt,
            ];
        } finally {
            if (!$lockHeldByOuterCallback) {
                $this->wpdb->query($this->wpdb->prepare('DO RELEASE_LOCK(%s)', $lockName));
            }
            if ($this->consumedReversalCheckpointKey !== null && function_exists('delete_option')) {
                delete_option($this->consumedReversalCheckpointKey);
                $this->consumedReversalCheckpointKey = null;
            }
        }
    }
}

