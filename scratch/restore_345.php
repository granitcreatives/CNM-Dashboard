<?php
/**
 * Hardened Atomic Recovery Tool: Pre-existing Records for Student IDs 3, 4, and 5.
 *
 * Requirements:
 * 1. Restricts CLI execution strictly to documented local database/site (DB_NAME='local', localhost, prefix 'wp_').
 * 2. Checks all preflight queries, schema introspection, and transaction statement results.
 * 3. Verifies both target tables support transactions (InnoDB).
 * 4. Aborts before any inserts if START TRANSACTION fails.
 * 5. Reports success only after checked COMMIT and a fresh post-commit read.
 * 6. Preserves strict NULL versus empty-string distinctions during post-restoration verification.
 * 7. Restores only the six checksum-verified backup rows; never overwrites existing records.
 * 8. Defaults to safe read-only DRY RUN mode; requires explicit '--execute' flag.
 *
 * Usage:
 *   Dry run (default):
 *     php scratch/restore_345.php
 *   Actual execution (requires explicit confirmation flag):
 *     php scratch/restore_345.php --execute
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    require_once __DIR__ . '/../app/public/wp-load.php';
}

class RecoveryTool345 {
    public const EXPECTED_BACKUP_SHA256 = 'ef08a5a1679805d2970ee5dbfcbe9050229bffc8510f0c09f2f95e7bd360f623';
    public const EXPECTED_DB_NAME = 'local';
    public const EXPECTED_PREFIX = 'wp_';
    public const ALLOWED_HOSTS = ['localhost', '127.0.0.1'];

    protected wpdb $wpdb;
    protected string $backupFilePath;

    public function __construct(?wpdb $wpdb = null, ?string $backupFilePath = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
        $this->backupFilePath = $backupFilePath ?? (__DIR__ . '/backup_readiness_rank_345.json');
    }

    /**
     * Enforce execution environment boundaries (CLI and documented local site).
     */
    public function enforceEnvironmentRestrictions(bool $allowTestBypass = false): void {
        if (PHP_SAPI !== 'cli' && !$allowTestBypass) {
            throw new RuntimeException("FATAL: Execution is restricted to CLI.");
        }

        if (!$allowTestBypass) {
            $rawHost = defined('DB_HOST') ? DB_HOST : '';
            $hostWithoutPort = explode(':', $rawHost)[0];
            $dbName = defined('DB_NAME') ? DB_NAME : '';

            if ($dbName !== self::EXPECTED_DB_NAME) {
                throw new RuntimeException(
                    "FATAL: Execution restricted to documented database '" . self::EXPECTED_DB_NAME . "'. Detected: '{$dbName}'."
                );
            }

            if (!in_array($hostWithoutPort, self::ALLOWED_HOSTS, true)) {
                throw new RuntimeException(
                    "FATAL: Execution restricted to local host ('" . implode("', '", self::ALLOWED_HOSTS) . "'). Detected: '{$rawHost}'."
                );
            }

            if ($this->wpdb->prefix !== self::EXPECTED_PREFIX) {
                throw new RuntimeException(
                    "FATAL: Execution restricted to documented table prefix '" . self::EXPECTED_PREFIX . "'. Detected: '{$this->wpdb->prefix}'."
                );
            }
        }
    }

    /**
     * Load and verify backup JSON integrity.
     *
     * @return array{readiness: array, rank: array}
     */
    public function loadAndVerifyBackup(): array {
        if (!file_exists($this->backupFilePath)) {
            throw new RuntimeException("FATAL: Backup file {$this->backupFilePath} does not exist.");
        }

        $actualHash = strtolower(hash_file('sha256', $this->backupFilePath));
        if ($actualHash !== self::EXPECTED_BACKUP_SHA256) {
            throw new RuntimeException(
                "FATAL: Backup file checksum mismatch!\nExpected: " . self::EXPECTED_BACKUP_SHA256 . "\nActual:   {$actualHash}"
            );
        }

        $rawJson = file_get_contents($this->backupFilePath);
        $data = json_decode($rawJson, true);
        if (!is_array($data) || !isset($data['readiness']) || !isset($data['rank'])) {
            throw new RuntimeException("FATAL: Backup JSON format is invalid or corrupted.");
        }

        if (count($data['readiness']) !== 3 || count($data['rank']) !== 3) {
            throw new RuntimeException("FATAL: Backup JSON does not contain exactly 3 readiness and 3 rank rows.");
        }

        return $data;
    }

    /**
     * Verify that target tables support ACID transactions (e.g. InnoDB).
     */
    public function verifyTransactionalStorageEngine(string $readinessTable, string $rankTable): void {
        $dbName = defined('DB_NAME') ? DB_NAME : $this->wpdb->dbname;
        $this->wpdb->last_error = '';

        $sql = $this->wpdb->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN (%s, %s)",
            $dbName,
            $readinessTable,
            $rankTable
        );
        $engines = $this->wpdb->get_results($sql, OBJECT_K);

        if (!empty($this->wpdb->last_error) || !is_array($engines)) {
            throw new RuntimeException("Failed inspecting table engines: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        foreach ([$readinessTable, $rankTable] as $tbl) {
            if (!isset($engines[$tbl])) {
                throw new RuntimeException("Target table `{$tbl}` not found in information_schema.");
            }
            $engine = strtoupper((string)($engines[$tbl]->ENGINE ?? ''));
            if ($engine !== 'INNODB' && $engine !== 'NDBCLUSTER' && $engine !== 'ROCKSDB') {
                throw new RuntimeException(
                    "FATAL: Target table `{$tbl}` engine is '{$engine}', which does not support atomic transactions."
                );
            }
        }
    }

    /**
     * Perform conflict check for target student IDs.
     */
    public function checkConflicts(string $readinessTable, string $rankTable, array $targetIds): void {
        $idList = implode(',', array_map('intval', $targetIds));

        $this->wpdb->last_error = '';
        $existingReadiness = $this->wpdb->get_col("SELECT student_id FROM `{$readinessTable}` WHERE student_id IN ({$idList})");
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Conflict pre-check query failed on `{$readinessTable}`: {$this->wpdb->last_error}");
        }

        $this->wpdb->last_error = '';
        $existingRank = $this->wpdb->get_col("SELECT student_id FROM `{$rankTable}` WHERE student_id IN ({$idList})");
        if (!empty($this->wpdb->last_error)) {
            throw new RuntimeException("Conflict pre-check query failed on `{$rankTable}`: {$this->wpdb->last_error}");
        }

        if (!empty($existingReadiness) || !empty($existingRank)) {
            $conflicts = [];
            if (!empty($existingReadiness)) {
                $conflicts[] = "{$readinessTable} contains IDs (" . implode(', ', $existingReadiness) . ")";
            }
            if (!empty($existingRank)) {
                $conflicts[] = "{$rankTable} contains IDs (" . implode(', ', $existingRank) . ")";
            }
            throw new RuntimeException("CONFLICT: Existing student records found. Overwrite is strictly refused: " . implode('; ', $conflicts));
        }
    }

    /**
     * Verify schema compatibility for all backup columns.
     */
    public function verifySchemaColumns(string $readinessTable, string $rankTable, array $data): void {
        $this->wpdb->last_error = '';
        $readinessCols = $this->wpdb->get_col("DESCRIBE `{$readinessTable}`");
        if (!empty($this->wpdb->last_error) || !is_array($readinessCols)) {
            throw new RuntimeException("Failed inspecting columns for `{$readinessTable}`: {$this->wpdb->last_error}");
        }

        $this->wpdb->last_error = '';
        $rankCols = $this->wpdb->get_col("DESCRIBE `{$rankTable}`");
        if (!empty($this->wpdb->last_error) || !is_array($rankCols)) {
            throw new RuntimeException("Failed inspecting columns for `{$rankTable}`: {$this->wpdb->last_error}");
        }

        $missingReadiness = array_diff(array_keys($data['readiness'][0]), $readinessCols);
        $missingRank = array_diff(array_keys($data['rank'][0]), $rankCols);

        if (!empty($missingReadiness) || !empty($missingRank)) {
            $errs = [];
            if (!empty($missingReadiness)) {
                $errs[] = "{$readinessTable} missing: " . implode(', ', $missingReadiness);
            }
            if (!empty($missingRank)) {
                $errs[] = "{$rankTable} missing: " . implode(', ', $missingRank);
            }
            throw new RuntimeException("Schema incompatibility: " . implode('; ', $errs));
        }
    }

    /**
     * Execute the restoration process with atomic transaction handling and strict post-commit verification.
     *
     * @param bool  $isExecute Whether to commit writes or perform read-only dry-run.
     * @param array $config    Overrides for isolated testing (readiness_table, rank_table, allow_test_bypass, test_hooks).
     * @return array Summary of restoration results.
     */
    public function execute(bool $isExecute, array $config = []): array {
        $allowTestBypass = !empty($config['allow_test_bypass']);
        $this->enforceEnvironmentRestrictions($allowTestBypass);

        $readinessTable = $config['readiness_table'] ?? "{$this->wpdb->prefix}cnm_readiness_states";
        $rankTable = $config['rank_table'] ?? "{$this->wpdb->prefix}cnm_rank_states";
        $targetIds = [3, 4, 5];

        $data = $this->loadAndVerifyBackup();

        // 1. Transactional engine verification
        $this->verifyTransactionalStorageEngine($readinessTable, $rankTable);

        // 2. Conflict pre-check
        $this->checkConflicts($readinessTable, $rankTable, $targetIds);

        // 3. Schema compatibility check
        $this->verifySchemaColumns($readinessTable, $rankTable, $data);

        // Dry run mode returns before transaction
        if (!$isExecute) {
            return [
                'status' => 'dry_run_clean',
                'mode' => 'DRY_RUN',
                'target_tables' => [$readinessTable, $rankTable],
                'target_ids' => $targetIds,
                'rows_validated' => 6,
            ];
        }

        // Test hooks for failure testing
        $hooks = $config['test_hooks'] ?? [];

        // 4. Start Transaction (Check result before ANY insert)
        $this->wpdb->last_error = '';
        if (!empty($hooks['simulate_start_failure'])) {
            $startResult = false;
            $this->wpdb->last_error = 'Simulated START TRANSACTION connection failure';
        } else {
            $startResult = $this->wpdb->query("START TRANSACTION");
        }

        if ($startResult === false || !empty($this->wpdb->last_error)) {
            $err = !empty($this->wpdb->last_error) ? $this->wpdb->last_error : 'Unknown START TRANSACTION error';
            throw new RuntimeException("START TRANSACTION failed: {$err}. Aborting before any inserts.");
        }

        $inTransaction = true;
        $committed = false;

        try {
            // 5. Checked Inserts for Readiness States
            foreach ($data['readiness'] as $row) {
                if (!empty($hooks['simulate_insert_readiness_failure']) && (int)$row['student_id'] === $hooks['simulate_insert_readiness_failure']) {
                    throw new RuntimeException("Simulated insert failure on readiness for student {$row['student_id']}");
                }

                $this->wpdb->last_error = '';
                $insertResult = $this->wpdb->insert($readinessTable, $row);
                if ($insertResult === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException(
                        "Failed inserting readiness row for student {$row['student_id']}: {$this->wpdb->last_error}"
                    );
                }
            }

            // 6. Checked Inserts for Rank States
            foreach ($data['rank'] as $row) {
                if (!empty($hooks['simulate_insert_rank_failure']) && (int)$row['student_id'] === $hooks['simulate_insert_rank_failure']) {
                    throw new RuntimeException("Simulated insert failure on rank for student {$row['student_id']}");
                }

                $this->wpdb->last_error = '';
                $insertResult = $this->wpdb->insert($rankTable, $row);
                if ($insertResult === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException(
                        "Failed inserting rank row for student {$row['student_id']}: {$this->wpdb->last_error}"
                    );
                }
            }

            // Test hook: simulate value mismatch in inserted data prior to pre-commit verification
            if (!empty($hooks['simulate_pre_commit_mismatch'])) {
                $this->wpdb->query("UPDATE `{$readinessTable}` SET readiness_score = 999 WHERE student_id = 3");
            }

            // 7. Pre-Commit Read & Verification INSIDE Transaction (Rolls back before persistence on mismatch)
            $this->wpdb->last_error = '';
            $uncommittedReadiness = $this->wpdb->get_results(
                "SELECT * FROM `{$readinessTable}` WHERE student_id IN (3, 4, 5)",
                ARRAY_A
            );
            if (!empty($this->wpdb->last_error) || count($uncommittedReadiness) !== 3) {
                throw new RuntimeException("Pre-commit read failed on `{$readinessTable}`: expected 3 rows, found " . count($uncommittedReadiness));
            }

            $this->wpdb->last_error = '';
            $uncommittedRank = $this->wpdb->get_results(
                "SELECT * FROM `{$rankTable}` WHERE student_id IN (3, 4, 5)",
                ARRAY_A
            );
            if (!empty($this->wpdb->last_error) || count($uncommittedRank) !== 3) {
                throw new RuntimeException("Pre-commit read failed on `{$rankTable}`: expected 3 rows, found " . count($uncommittedRank));
            }

            // verifyExactRowMatching INSIDE transaction BEFORE commit
            $this->verifyExactRowMatching($data['readiness'], $uncommittedReadiness, $readinessTable, 'Pre-commit');
            $this->verifyExactRowMatching($data['rank'], $uncommittedRank, $rankTable, 'Pre-commit');

            // 8. Checked Commit
            $this->wpdb->last_error = '';
            if (!empty($hooks['simulate_commit_failure'])) {
                $commitResult = false;
                $this->wpdb->last_error = 'Simulated deadlock / commit failure';
            } else {
                $commitResult = $this->wpdb->query("COMMIT");
            }

            if ($commitResult === false || !empty($this->wpdb->last_error)) {
                $commitErr = !empty($this->wpdb->last_error) ? $this->wpdb->last_error : 'Unknown COMMIT failure';
                throw new RuntimeException("COMMIT failed: {$commitErr}");
            }

            $committed = true;
            $inTransaction = false;

            // 9. Fresh Post-Commit Read and Strict Column Verification (Preserving NULL vs Empty-String)
            if (!empty($hooks['simulate_post_commit_verification_failure'])) {
                throw new RuntimeException("Simulated post-commit verification discrepancy");
            }

            $this->wpdb->last_error = '';
            $freshReadiness = $this->wpdb->get_results(
                "SELECT * FROM `{$readinessTable}` WHERE student_id IN (3, 4, 5)",
                ARRAY_A
            );
            if (!empty($this->wpdb->last_error) || count($freshReadiness) !== 3) {
                throw new RuntimeException("Post-commit read failed on `{$readinessTable}`: expected 3 rows, found " . count($freshReadiness));
            }

            $this->wpdb->last_error = '';
            $freshRank = $this->wpdb->get_results(
                "SELECT * FROM `{$rankTable}` WHERE student_id IN (3, 4, 5)",
                ARRAY_A
            );
            if (!empty($this->wpdb->last_error) || count($freshRank) !== 3) {
                throw new RuntimeException("Post-commit read failed on `{$rankTable}`: expected 3 rows, found " . count($freshRank));
            }

            $this->verifyExactRowMatching($data['readiness'], $freshReadiness, $readinessTable, 'Post-commit');
            $this->verifyExactRowMatching($data['rank'], $freshRank, $rankTable, 'Post-commit');

            return [
                'status' => 'success',
                'mode' => 'EXECUTE',
                'restored_readiness' => count($data['readiness']),
                'restored_rank' => count($data['rank']),
                'target_ids' => $targetIds,
                'verified_pre_commit' => true,
                'verified_post_commit' => true,
            ];
        } catch (Throwable $e) {
            if ($inTransaction && !$committed) {
                $this->wpdb->last_error = '';
                if (!empty($hooks['simulate_rollback_failure'])) {
                    $rbResult = false;
                    $this->wpdb->last_error = 'Simulated connection failure during ROLLBACK';
                } else {
                    $rbResult = $this->wpdb->query("ROLLBACK");
                }

                if ($rbResult === false || !empty($this->wpdb->last_error)) {
                    $rbErr = !empty($this->wpdb->last_error) ? $this->wpdb->last_error : 'Unknown ROLLBACK error';
                    throw new RuntimeException(
                        "Pre-commit failure (" . $e->getMessage() . ") and ROLLBACK failed ({$rbErr}). Transaction state is uncertain.",
                        0,
                        $e
                    );
                }

                throw new RuntimeException($e->getMessage() . ". Transaction rolled back.", 0, $e);
            }

            if ($committed) {
                // Post-commit failure: report as "committed; verification failed" without implying rollback undid it.
                $msg = $e->getMessage();
                if (!str_contains($msg, 'committed; verification failed')) {
                    $msg = "committed; verification failed. {$msg}";
                }
                throw new RuntimeException($msg, 0, $e);
            }

            throw $e;
        }
    }

    /**
     * Strict column-by-column verification preserving NULL versus empty-string distinction.
     */
    public function verifyExactRowMatching(array $expectedRows, array $actualRows, string $tableName, string $context = 'Row'): void {
        $actualById = [];
        foreach ($actualRows as $act) {
            $actualById[(int)$act['student_id']] = $act;
        }

        foreach ($expectedRows as $exp) {
            $sid = (int)$exp['student_id'];
            if (!isset($actualById[$sid])) {
                throw new RuntimeException("{$context} verification failed: student ID {$sid} missing from `{$tableName}`.");
            }

            $act = $actualById[$sid];
            foreach ($exp as $col => $expVal) {
                if (!array_key_exists($col, $act)) {
                    throw new RuntimeException("{$context} verification failed: column '{$col}' missing on `{$tableName}` for student {$sid}.");
                }

                $actVal = $act[$col];

                // Strict NULL versus empty-string distinction
                if ($expVal === null && $actVal !== null) {
                    throw new RuntimeException(
                        "{$context} mismatch on `{$tableName}`.{$col} for student {$sid}: expected strict NULL, got " . var_export($actVal, true)
                    );
                }

                if ($expVal !== null && $actVal === null) {
                    throw new RuntimeException(
                        "{$context} mismatch on `{$tableName}`.{$col} for student {$sid}: expected " . var_export($expVal, true) . ", got strict NULL"
                    );
                }

                if ($expVal !== null && (string)$actVal !== (string)$expVal) {
                    throw new RuntimeException(
                        "{$context} mismatch on `{$tableName}`.{$col} for student {$sid}: expected '{$expVal}', got '{$actVal}'"
                    );
                }
            }
        }
    }

    /**
     * CLI Runner.
     */
    public function executeCli(bool $isExecute): int {
        echo "====================================================================\n";
        echo "HARDENED RECOVERY REVIEW & RESTORATION TOOL: STUDENT IDs 3, 4, 5\n";
        echo "====================================================================\n";
        echo "Mode:                  " . ($isExecute ? "EXECUTE (Live Transactional Write)" : "DRY RUN (Read-Only Preview)") . "\n";
        echo "Backup Path:           {$this->backupFilePath}\n";
        echo "Backup SHA-256:        " . self::EXPECTED_BACKUP_SHA256 . " (VERIFIED)\n";
        echo "Database Host:         " . DB_HOST . "\n";
        echo "Database Name:         " . DB_NAME . "\n";
        echo "Table Prefix:          {$this->wpdb->prefix}\n";
        echo "Target Tables:         {$this->wpdb->prefix}cnm_readiness_states, {$this->wpdb->prefix}cnm_rank_states\n";
        echo "====================================================================\n\n";

        try {
            $data = $this->loadAndVerifyBackup();

            echo "[1/4] BACKUP INVENTORY (6 Total Rows)\n";
            echo "  Readiness States (" . count($data['readiness']) . " rows):\n";
            foreach ($data['readiness'] as $i => $row) {
                echo "    [" . ($i + 1) . "] student_id={$row['student_id']}, score={$row['readiness_score']}, state='{$row['readiness_state']}', last_calculated='{$row['last_calculated_at']}'\n";
            }
            echo "  Rank States (" . count($data['rank']) . " rows):\n";
            foreach ($data['rank'] as $i => $row) {
                echo "    [" . ($i + 1) . "] student_id={$row['student_id']}, rank='{$row['predicted_rank']}', tier='{$row['preparation_tier']}', last_calculated='{$row['last_calculated_at']}'\n";
            }
            echo "\n";

            echo "[2/4] PREFLIGHT ENGINE & CONFLICT CHECKS\n";
            $res = $this->execute($isExecute);

            if ($res['status'] === 'dry_run_clean') {
                echo "  [OK] Transactional storage engine (InnoDB) verified for both tables.\n";
                echo "  [OK] No conflicting rows found in target tables for IDs (3, 4, 5).\n";
                echo "  [OK] Schema column compatibility verified for all backup attributes.\n\n";
                echo "[3/4] EXECUTION / RESTORATION\n";
                echo "  DRY RUN: 6 rows validated for atomic insertion.\n";
                echo "  No database mutations performed.\n\n";
                echo "[4/4] SUMMARY\n";
                echo "  DRY RUN RESULT: CLEAN (Zero conflicts, schema fully compatible)\n";
                echo "  To execute this restoration transaction against the working database, run:\n";
                echo "    php scratch/restore_345.php --execute\n";
                return 0;
            }

            echo "\nSUCCESS: Transaction committed. All 6 records successfully restored with 100% column fidelity.\n";
            return 0;
        } catch (Throwable $e) {
            fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n");
            return 1;
        }
    }
}

// CLI Execution entrypoint
if (php_sapi_name() === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    $tool = new RecoveryTool345();
    $isExecute = in_array('--execute', $argv, true);
    exit($tool->executeCli($isExecute));
}
