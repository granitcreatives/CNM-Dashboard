<?php
/**
 * F8 Verified Database Migrations Test Suite
 *
 * Comprehensive verification covering Sprint 0 finding F8:
 * 1. SQL execution failure halts migration, throws MigrationSqlException, version unchanged.
 * 2. SQL succeeds but required schema postcondition is missing -> throws MigrationPostconditionException, version unchanged.
 * 3. Failed migration prevents later migrations from executing.
 * 4. Version remains strictly unchanged at pre-failure level.
 * 5. Safe recovery after partially completed schema changes (accounting for MySQL DDL implicit commits).
 * 6. Safe recovery for column additions (addColumnIfNotExists skips existing columns without crashing).
 * 7. Successful migration and repeat invocation (idempotency, skipping already applied).
 * 8. SchemaInspector verification (tables, columns, indexes, constraints, assertions).
 * 9. Rollback failure handling with checked SQL and version preservation.
 * 10. Actual production migrations verification (Entitlements, ReviewQueue, MockAutopsy, SnapshotColumns).
 *
 * Safety & Isolation Guarantees:
 * - Student 95 row 24 invariant check before and after execution.
 * - Isolated disposable test tables with unique run-specific prefix (wp_test_f8_*).
 * - Isolated VersionManager instances using dedicated test options.
 * - Guaranteed teardown in finally block.
 * - Zero modification of pre-existing records or persistent state.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\Migrator;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Database\SchemaInspector;
use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Contracts\MigrationInterface;
use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\Exceptions\MigrationException;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;
use CNM\Dashboard\Database\Migrations\AddEntitlementsTablesMigration;
use CNM\Dashboard\Database\Migrations\AddReviewQueueTablesMigration;
use CNM\Dashboard\Database\Migrations\AddMockAutopsyTablesMigration;
use CNM\Dashboard\Database\Migrations\AddSprint1DashboardSnapshotColumnsMigration;

class F8VerifiedMigrationsTest {
    protected int $passCount = 0;
    protected int $failCount = 0;
    protected ?array $initialInvariant = null;
    protected string $runId;
    protected array $createdTestTables = [];
    protected array $createdTestOptions = [];

    public function __construct() {
        $this->runId = substr(md5(uniqid((string)mt_rand(), true)), 0, 8);
    }

    public function runAll(): void {
        echo "\n======================================================\n";
        echo "RUNNING F8 VERIFIED DATABASE MIGRATIONS TEST SUITE\n";
        echo "Run ID: {$this->runId}\n";
        echo "======================================================\n\n";

        $this->checkPreConditions();

        try {
            $this->test1_SqlExecutionFailure();
            $this->test2_MissingSchemaPostcondition();
            $this->test3_FailedMigrationPreventsLaterMigrations();
            $this->test4_VersionUnchangedOnFailure();
            $this->test5_SafeRecoveryAfterPartialDDLImplicitCommit();
            $this->test6_SafeRecoveryForColumnAdditions();
            $this->test7_SuccessfulMigrationAndRepeatInvocation();
            $this->test8_SchemaInspectorIntrospectionAndAssertions();
            $this->test9_RollbackFailureHandling();
            $this->test10_ProductionMigrationsPostconditions();
            $this->test11_IsolatedRegressions();
        } finally {
            $this->teardown();
            $this->checkPostConditions();
        }

        echo "\n------------------------------------------------------\n";
        echo "F8 TEST SUMMARY: Passed: {$this->passCount} | Failed: {$this->failCount}\n";
        echo "------------------------------------------------------\n\n";

        if ($this->failCount > 0) {
            exit(1);
        }
    }

    protected function assert(bool $condition, string $message, string $details = ''): void {
        if ($condition) {
            $this->passCount++;
            echo "  [PASS] {$message}\n";
            if (!empty($details)) {
                echo "         └─ {$details}\n";
            }
        } else {
            $this->failCount++;
            echo "  [FAIL] {$message}\n";
            if (!empty($details)) {
                echo "         └─ {$details}\n";
            }
        }
    }

    protected function checkPreConditions(): void {
        global $wpdb;
        $row = $wpdb->get_row(
            "SELECT id, student_id, tool_type, updated_at FROM wp_cnm_universal_tool_states WHERE id = 24",
            ARRAY_A
        );

        $this->assert(
            !empty($row) && (int)$row['student_id'] === 95 && $row['tool_type'] === 'power_planner',
            'Pre-condition: Student 95 row 24 invariant exists',
            'Expected student_id=95, tool_type=power_planner, updated_at=2026-10-16 13:44:05'
        );

        $this->initialInvariant = $row;
    }

    protected function checkPostConditions(): void {
        global $wpdb;
        $row = $wpdb->get_row(
            "SELECT id, student_id, tool_type, updated_at FROM wp_cnm_universal_tool_states WHERE id = 24",
            ARRAY_A
        );

        $intact = ($row === $this->initialInvariant);
        $this->assert(
            $intact,
            'Post-condition Invariant: Student 95 row 24 remained 100% unchanged',
            "Row 24 student_id: {$row['student_id']}, updated_at: {$row['updated_at']}"
        );
    }

    protected function createIsolatedVersionManager(string $suffix = ''): VersionManager {
        $key = "_test_cnm_db_ver_{$this->runId}_{$suffix}";
        $this->createdTestOptions[] = $key;
        return new VersionManager($key);
    }

    protected function trackTable(string $table): string {
        global $wpdb;
        $full = str_starts_with($table, $wpdb->prefix) ? $table : $wpdb->prefix . $table;
        if (!in_array($full, $this->createdTestTables, true)) {
            $this->createdTestTables[] = $full;
        }
        return $full;
    }

    protected function teardown(): void {
        global $wpdb;
        echo "\n[Cleaning up isolated test fixtures...]\n";

        // Drop disposable test tables
        foreach ($this->createdTestTables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        }

        // Delete disposable test options
        foreach ($this->createdTestOptions as $opt) {
            delete_option($opt);
        }

        echo "Cleaned up " . count($this->createdTestTables) . " test tables and " . count($this->createdTestOptions) . " test options.\n";
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 1: SQL Execution Failure
    // ──────────────────────────────────────────────────────────────────────────
    protected function test1_SqlExecutionFailure(): void {
        echo "\n[Test 1: SQL Execution Failure Halts Migration & Leaves Version Unchanged]\n";

        $vm = $this->createIsolatedVersionManager('test1');
        $migrator = new Migrator($vm);

        // A migration with broken SQL syntax
        $failingMigration = new class('1.1.0') extends AbstractMigration {
            protected string $ver;
            public function __construct(string $ver) { parent::__construct(); $this->ver = $ver; }
            public function getVersion(): string { return $this->ver; }
            public function up(): void {
                $this->executeSql("CREATE TABLE THIS IS MALFORMED SQL SYNTAX (;;;");
            }
            public function down(): void {}
        };

        $migrator->registerMigration($failingMigration);

        $caughtException = null;
        try {
            $migrator->run('1.1.0');
        } catch (MigrationSqlException $e) {
            $caughtException = $e;
        } catch (Throwable $e) {
            $caughtException = $e;
        }

        $this->assert(
            $caughtException instanceof MigrationSqlException,
            '1.1 Checked SQL error threw MigrationSqlException',
            $caughtException ? $caughtException->getMessage() : 'No exception thrown'
        );

        $this->assert(
            $caughtException && $caughtException->getMigrationVersion() === '1.1.0',
            '1.2 Exception correctly reported the failed migration version (1.1.0)'
        );

        $this->assert(
            $caughtException && !empty($caughtException->getSqlError()),
            '1.3 Exception captured exact MySQL error details'
        );

        $this->assert(
            $vm->getCurrentVersion() === '0.0.0',
            '1.4 Schema version remained strictly at 0.0.0 (not advanced on SQL error)'
        );

        $failedReport = $migrator->getLastFailedMigration();
        $this->assert(
            $failedReport !== null && $failedReport['version'] === '1.1.0',
            '1.5 Migrator recorded structured failure report for diagnostics'
        );

        // Also test unchecked SQL error from raw $wpdb->query that didn't throw
        $vm2 = $this->createIsolatedVersionManager('test1_raw');
        $migrator2 = new Migrator($vm2);

        $rawFailingMigration = new class('1.2.0') implements MigrationInterface, VerifiedMigrationInterface {
            public function getVersion(): string { return '1.2.0'; }
            public function up(): void {
                global $wpdb;
                // Raw $wpdb->query returns false and sets $wpdb->last_error without throwing PHP exception
                $wpdb->query("SELECT * FROM table_that_does_not_exist_xyz_99999");
            }
            public function down(): void {}
            public function assertPostconditions(): void {}
        };

        $migrator2->registerMigration($rawFailingMigration);

        $caughtRaw = null;
        try {
            $migrator2->run('1.2.0');
        } catch (MigrationSqlException $e) {
            $caughtRaw = $e;
        } catch (Throwable $e) {
            $caughtRaw = $e;
        }

        $this->assert(
            $caughtRaw instanceof MigrationSqlException,
            '1.6 Unchecked $wpdb->query error intercepted by Migrator post-up check',
            $caughtRaw ? $caughtRaw->getMessage() : 'Unchecked error was falsely ignored!'
        );

        $this->assert(
            $vm2->getCurrentVersion() === '0.0.0',
            '1.7 Version remains 0.0.0 even when raw query failed without native exception'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 2: Missing Schema Postcondition
    // ──────────────────────────────────────────────────────────────────────────
    protected function test2_MissingSchemaPostcondition(): void {
        echo "\n[Test 2: SQL Succeeds But Missing Postcondition Halts Upgrade]\n";

        $vm = $this->createIsolatedVersionManager('test2');
        $migrator = new Migrator($vm);

        // Migration runs valid SQL, but required table was not created
        $missingTableMigration = new class('1.5.0') extends AbstractMigration {
            protected string $ver;
            public function __construct(string $ver) {
                parent::__construct();
                $this->ver = $ver;
                $this->requiredTables = ['test_f8_missing_table_xyz'];
            }
            public function getVersion(): string { return $this->ver; }
            public function up(): void {
                // Executes harmless valid query
                $this->executeSql("SELECT 1;");
            }
            public function down(): void {}
        };

        $migrator->registerMigration($missingTableMigration);

        $caught = null;
        try {
            $migrator->run('1.5.0');
        } catch (MigrationPostconditionException $e) {
            $caught = $e;
        } catch (Throwable $e) {
            $caught = $e;
        }

        $this->assert(
            $caught instanceof MigrationPostconditionException,
            '2.1 Missing required table threw MigrationPostconditionException',
            $caught ? $caught->getMessage() : 'No exception thrown'
        );

        $this->assert(
            $caught && $caught->getElementType() === 'table',
            '2.2 Postcondition exception identified missing element type as "table"'
        );

        $this->assert(
            $vm->getCurrentVersion() === '0.0.0',
            '2.3 Schema version was NOT advanced when required table was missing'
        );

        // Now test missing column postcondition
        $tblName = $this->trackTable('test_f8_postcond_tbl');
        global $wpdb;
        $wpdb->query("CREATE TABLE `{$tblName}` (id INT AUTO_INCREMENT PRIMARY KEY) {$wpdb->get_charset_collate()};");

        $vmCol = $this->createIsolatedVersionManager('test2_col');
        $migratorCol = new Migrator($vmCol);

        $missingColMigration = new class('1.6.0', $tblName) extends AbstractMigration {
            protected string $ver;
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->ver = $ver;
                $this->tbl = $tbl;
                $this->requiredColumns = [$tbl => ['id', 'non_existent_column_abc']];
            }
            public function getVersion(): string { return $this->ver; }
            public function up(): void {
                $this->executeSql("SELECT 1;");
            }
            public function down(): void {}
        };

        $migratorCol->registerMigration($missingColMigration);

        $caughtCol = null;
        try {
            $migratorCol->run('1.6.0');
        } catch (MigrationPostconditionException $e) {
            $caughtCol = $e;
        } catch (Throwable $e) {
            $caughtCol = $e;
        }

        $this->assert(
            $caughtCol instanceof MigrationPostconditionException,
            '2.4 Missing required column threw MigrationPostconditionException',
            $caughtCol ? $caughtCol->getMessage() : 'No exception'
        );

        $this->assert(
            $caughtCol && $caughtCol->getElementType() === 'column',
            '2.5 Postcondition exception identified missing element type as "column"'
        );

        $this->assert(
            $vmCol->getCurrentVersion() === '0.0.0',
            '2.6 Schema version remained 0.0.0 when required column was missing'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 3: Failed Migration Prevents Later Migrations
    // ──────────────────────────────────────────────────────────────────────────
    protected function test3_FailedMigrationPreventsLaterMigrations(): void {
        echo "\n[Test 3: Failed Migration Prevents Later Migrations From Executing]\n";

        $vm = $this->createIsolatedVersionManager('test3');
        $migrator = new Migrator($vm);

        $tbl1 = $this->trackTable('test_f8_step1');
        $tbl3 = $this->trackTable('test_f8_step3');

        // Migration 1.0.0: succeeds
        $m1 = new class('1.0.0', $tbl1) extends AbstractMigration {
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->tbl = $tbl;
                $this->requiredTables = [$tbl];
            }
            public function getVersion(): string { return '1.0.0'; }
            public function up(): void {
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tbl}` (id INT PRIMARY KEY);");
            }
            public function down(): void {
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tbl}`;");
            }
        };

        // Migration 1.1.0: fails on SQL error
        $m2 = new class extends AbstractMigration {
            public function getVersion(): string { return '1.1.0'; }
            public function up(): void {
                $this->executeSql("INVALID SQL THAT FAILS 1.1.0;");
            }
            public function down(): void {}
        };

        // Migration 1.2.0: would succeed if reached
        $m3 = new class('1.2.0', $tbl3) extends AbstractMigration {
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->tbl = $tbl;
                $this->requiredTables = [$tbl];
            }
            public function getVersion(): string { return '1.2.0'; }
            public function up(): void {
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tbl}` (id INT PRIMARY KEY);");
            }
            public function down(): void {
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tbl}`;");
            }
        };

        $migrator->registerMigration($m1);
        $migrator->registerMigration($m2);
        $migrator->registerMigration($m3);

        $caught = null;
        try {
            $migrator->run('1.2.0');
        } catch (Throwable $e) {
            $caught = $e;
        }

        $this->assert(
            $caught instanceof MigrationException,
            '3.1 Migrator halted with exception on migration 1.1.0'
        );

        $inspector = $migrator->getSchemaInspector();
        $this->assert(
            $inspector->tableExists($tbl1),
            '3.2 Migration 1.0.0 table was created and verified'
        );

        $this->assert(
            !$inspector->tableExists($tbl3),
            '3.3 Migration 1.2.0 table was NEVER created (sequence halted at 1.1.0)'
        );

        $this->assert(
            $vm->getCurrentVersion() === '1.0.0',
            '3.4 Recorded version is strictly 1.0.0 (does not reflect 1.1.0 or 1.2.0)'
        );

        $applied = $migrator->getAppliedMigrations();
        $this->assert(
            $applied === ['1.0.0'],
            '3.5 Migrator reported applied migrations as exactly [1.0.0]'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 4: Version Unchanged On Failure
    // ──────────────────────────────────────────────────────────────────────────
    protected function test4_VersionUnchangedOnFailure(): void {
        echo "\n[Test 4: Schema Version Remains Strictly Unchanged on Failure]\n";

        $vm = $this->createIsolatedVersionManager('test4');
        $vm->updateVersion('2.5.0');

        $migrator = new Migrator($vm);

        $failing = new class extends AbstractMigration {
            public function getVersion(): string { return '2.6.0'; }
            public function up(): void {
                throw new RuntimeException("Simulated business logic validation failure inside migration up()");
            }
            public function down(): void {}
        };

        $migrator->registerMigration($failing);

        try {
            $migrator->run('2.6.0');
        } catch (Throwable $e) {
            // Expected
        }

        $this->assert(
            $vm->getCurrentVersion() === '2.5.0',
            '4.1 Version remained strictly at 2.5.0 after failed 2.6.0 attempt'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 5: Safe Recovery After Partial DDL Implicit Commit
    // ──────────────────────────────────────────────────────────────────────────
    protected function test5_SafeRecoveryAfterPartialDDLImplicitCommit(): void {
        echo "\n[Test 5: Safe Recovery After Partial DDL Implicit Commit (MySQL Invariant)]\n";

        $vm = $this->createIsolatedVersionManager('test5');
        $migrator = new Migrator($vm);

        $tblA = $this->trackTable('test_f8_partial_a');
        $tblB = $this->trackTable('test_f8_partial_b');

        // Step 1: Migration that creates table A (which commits via MySQL DDL),
        // then encounters an error before creating table B.
        $partialMigration = new class('3.0.0', $tblA, $tblB, true) extends AbstractMigration {
            protected string $tblA;
            protected string $tblB;
            protected bool $shouldFail;

            public function __construct(string $ver, string $tblA, string $tblB, bool $shouldFail) {
                parent::__construct();
                $this->tblA = $tblA;
                $this->tblB = $tblB;
                $this->shouldFail = $shouldFail;
                $this->requiredTables = [$tblA, $tblB];
            }

            public function getVersion(): string { return '3.0.0'; }

            public function up(): void {
                // Step A: Table A created and committed by MySQL
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tblA}` (id INT PRIMARY KEY);");

                if ($this->shouldFail) {
                    // Step B fails!
                    throw new RuntimeException("Simulated mid-migration failure after Table A was committed");
                }

                // Step B: Table B created
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tblB}` (id INT PRIMARY KEY);");
            }

            public function down(): void {
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tblB}`;");
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tblA}`;");
            }
        };

        $migrator->registerMigration($partialMigration);

        $firstRunCaught = false;
        try {
            $migrator->run('3.0.0');
        } catch (Throwable $e) {
            $firstRunCaught = true;
        }

        $inspector = $migrator->getSchemaInspector();

        $this->assert($firstRunCaught, '5.1 Initial partial execution threw exception as expected');
        $this->assert($inspector->tableExists($tblA), '5.2 Table A exists in MySQL due to DDL implicit commit');
        $this->assert(!$inspector->tableExists($tblB), '5.3 Table B does not exist');
        $this->assert($vm->getCurrentVersion() === '0.0.0', '5.4 Schema version remains at 0.0.0 (not advanced)');

        // Step 2: Now simulate safe retry with fixed migration logic
        // Because the migration uses CREATE TABLE IF NOT EXISTS, Table A does NOT crash with "Table already exists"
        $fixedMigration = new class('3.0.0', $tblA, $tblB, false) extends AbstractMigration {
            protected string $tblA;
            protected string $tblB;
            public function __construct(string $ver, string $tblA, string $tblB, bool $fail) {
                parent::__construct();
                $this->tblA = $tblA;
                $this->tblB = $tblB;
                $this->requiredTables = [$tblA, $tblB];
            }
            public function getVersion(): string { return '3.0.0'; }
            public function up(): void {
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tblA}` (id INT PRIMARY KEY);");
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tblB}` (id INT PRIMARY KEY);");
            }
            public function down(): void {
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tblB}`;");
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tblA}`;");
            }
        };

        $migrator2 = new Migrator($vm);
        $migrator2->registerMigration($fixedMigration);

        $applied = $migrator2->run('3.0.0');

        $this->assert($inspector->tableExists($tblA), '5.5 Table A verified present after retry');
        $this->assert($inspector->tableExists($tblB), '5.6 Table B verified created after retry');
        $this->assert($vm->getCurrentVersion() === '3.0.0', '5.7 Version successfully advanced to 3.0.0 after retry');
        $this->assert($applied === ['3.0.0'], '5.8 Migrator reported 3.0.0 successfully applied');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 6: Safe Recovery For Column Additions
    // ──────────────────────────────────────────────────────────────────────────
    protected function test6_SafeRecoveryForColumnAdditions(): void {
        echo "\n[Test 6: Safe Recovery For Column Additions (addColumnIfNotExists)]\n";

        $vm = $this->createIsolatedVersionManager('test6');
        $tbl = $this->trackTable('test_f8_col_retry');

        global $wpdb;
        $wpdb->query("CREATE TABLE `{$tbl}` (id INT AUTO_INCREMENT PRIMARY KEY) {$wpdb->get_charset_collate()};");

        $migrator = new Migrator($vm);

        // First attempt: adds col_one (succeeds, DDL implicit commit), then fails before col_two
        $partialColMigration = new class('4.0.0', $tbl) extends AbstractMigration {
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->tbl = $tbl;
                $this->requiredColumns = [$tbl => ['id', 'col_one', 'col_two']];
            }
            public function getVersion(): string { return '4.0.0'; }
            public function up(): void {
                $this->addColumnIfNotExists($this->tbl, 'col_one', 'VARCHAR(50) DEFAULT NULL');
                throw new RuntimeException("Simulated failure between col_one and col_two");
            }
            public function down(): void {}
        };

        $migrator->registerMigration($partialColMigration);

        try {
            $migrator->run('4.0.0');
        } catch (Throwable $e) {
            // Expected
        }

        $inspector = $migrator->getSchemaInspector();
        $this->assert($inspector->columnExists($tbl, 'col_one'), '6.1 Column col_one was committed by MySQL');
        $this->assert(!$inspector->columnExists($tbl, 'col_two'), '6.2 Column col_two does not exist');
        $this->assert($vm->getCurrentVersion() === '0.0.0', '6.3 Version remains 0.0.0');

        // Second attempt: fixed migration adds both columns.
        // addColumnIfNotExists must detect col_one and SKIP it without crashing on Duplicate column name!
        $fixedColMigration = new class('4.0.0', $tbl) extends AbstractMigration {
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->tbl = $tbl;
                $this->requiredColumns = [$tbl => ['id', 'col_one', 'col_two']];
            }
            public function getVersion(): string { return '4.0.0'; }
            public function up(): void {
                $addedOne = $this->addColumnIfNotExists($this->tbl, 'col_one', 'VARCHAR(50) DEFAULT NULL');
                $addedTwo = $this->addColumnIfNotExists($this->tbl, 'col_two', 'INT DEFAULT 0 NOT NULL');

                // col_one should return false (already present, skipped safely)
                // col_two should return true (newly added)
                if ($addedOne !== false || $addedTwo !== true) {
                    throw new RuntimeException("addColumnIfNotExists return state mismatch!");
                }
            }
            public function down(): void {
                $this->dropColumnIfExists($this->tbl, 'col_two');
                $this->dropColumnIfExists($this->tbl, 'col_one');
            }
        };

        $migrator2 = new Migrator($vm);
        $migrator2->registerMigration($fixedColMigration);

        $applied = $migrator2->run('4.0.0');

        $this->assert($inspector->columnExists($tbl, 'col_one'), '6.4 Column col_one exists');
        $this->assert($inspector->columnExists($tbl, 'col_two'), '6.5 Column col_two exists');
        $this->assert($vm->getCurrentVersion() === '4.0.0', '6.6 Version successfully advanced to 4.0.0');
        $this->assert($applied === ['4.0.0'], '6.7 Applied list contains 4.0.0');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 7: Successful Migration and Repeat Invocation (Idempotency)
    // ──────────────────────────────────────────────────────────────────────────
    protected function test7_SuccessfulMigrationAndRepeatInvocation(): void {
        echo "\n[Test 7: Successful Migration and Repeat Invocation (Idempotency)]\n";

        $vm = $this->createIsolatedVersionManager('test7');
        $migrator = new Migrator($vm);

        $tbl = $this->trackTable('test_f8_idempotent');

        $migration = new class('5.0.0', $tbl) extends AbstractMigration {
            protected string $tbl;
            public function __construct(string $ver, string $tbl) {
                parent::__construct();
                $this->tbl = $tbl;
                $this->requiredTables = [$tbl];
                $this->requiredColumns = [$tbl => ['id', 'status']];
                $this->requiredIndexes = [$tbl => ['PRIMARY']];
            }
            public function getVersion(): string { return '5.0.0'; }
            public function up(): void {
                $this->executeSql("CREATE TABLE IF NOT EXISTS `{$this->tbl}` (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    status VARCHAR(20) NOT NULL DEFAULT 'active'
                );");
            }
            public function down(): void {
                $this->executeSql("DROP TABLE IF EXISTS `{$this->tbl}`;");
            }
        };

        $migrator->registerMigration($migration);

        // First run: executes and advances version
        $firstRun = $migrator->run('5.0.0');
        $this->assert($firstRun === ['5.0.0'], '7.1 First invocation executed migration 5.0.0');
        $this->assert($vm->getCurrentVersion() === '5.0.0', '7.2 Version recorded as 5.0.0');
        $this->assert($migrator->getSchemaInspector()->tableExists($tbl), '7.3 Table exists');

        // Second run: should be completely idempotent, no-op
        $secondRun = $migrator->run('5.0.0');
        $this->assert($secondRun === [], '7.4 Repeat invocation returned empty array (0 migrations run)');
        $this->assert($vm->getCurrentVersion() === '5.0.0', '7.5 Version remained at 5.0.0');
        $this->assert($migrator->getPendingMigrations('5.0.0') === [], '7.6 Pending migrations is empty');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 8: SchemaInspector Introspection and Assertions
    // ──────────────────────────────────────────────────────────────────────────
    protected function test8_SchemaInspectorIntrospectionAndAssertions(): void {
        echo "\n[Test 8: SchemaInspector Introspection and Assertions]\n";

        global $wpdb;
        $inspector = new SchemaInspector($wpdb);

        $tbl = $this->trackTable('test_f8_inspector');
        $wpdb->query("CREATE TABLE `{$tbl}` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(100) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            KEY idx_title (title),
            UNIQUE KEY uq_user_title (user_id, title)
        ) {$wpdb->get_charset_collate()};");

        // 8.1 Table inspection
        $this->assert($inspector->tableExists($tbl), '8.1 tableExists returned true for existing table');
        $this->assert(!$inspector->tableExists('non_existent_table_xyz_000'), '8.2 tableExists returned false for non-existent table');

        // 8.2 Column inspection
        $this->assert($inspector->columnExists($tbl, 'id'), '8.3 columnExists returned true for column "id"');
        $this->assert($inspector->columnExists($tbl, 'title'), '8.4 columnExists returned true for column "title"');
        $this->assert(!$inspector->columnExists($tbl, 'ghost_col'), '8.5 columnExists returned false for missing column');

        // 8.3 Index inspection
        $this->assert($inspector->indexExists($tbl, 'PRIMARY'), '8.6 indexExists returned true for PRIMARY key');
        $this->assert($inspector->indexExists($tbl, 'idx_title'), '8.7 indexExists returned true for idx_title');
        $this->assert($inspector->indexExists($tbl, 'uq_user_title'), '8.8 indexExists returned true for uq_user_title');
        $this->assert(!$inspector->indexExists($tbl, 'non_existent_idx'), '8.9 indexExists returned false for missing index');

        // 8.4 Column & index list retrieval
        $cols = $inspector->getColumns($tbl);
        $this->assert(in_array('id', $cols, true) && in_array('title', $cols, true), '8.10 getColumns returned table columns');

        $indexes = $inspector->getIndexes($tbl);
        $this->assert(in_array('idx_title', $indexes, true), '8.11 getIndexes returned index names');

        // 8.5 Assertions throwing MigrationPostconditionException
        $threwTable = false;
        try {
            $inspector->assertTableExists('ghost_table_123', '9.0.0', 'TestMigration');
        } catch (MigrationPostconditionException $e) {
            $threwTable = true;
        }
        $this->assert($threwTable, '8.12 assertTableExists threw MigrationPostconditionException for missing table');

        $threwCol = false;
        try {
            $inspector->assertColumnExists($tbl, 'ghost_col_456', '9.0.0', 'TestMigration');
        } catch (MigrationPostconditionException $e) {
            $threwCol = true;
        }
        $this->assert($threwCol, '8.13 assertColumnExists threw MigrationPostconditionException for missing column');

        $threwIdx = false;
        try {
            $inspector->assertIndexExists($tbl, 'ghost_idx_789', '9.0.0', 'TestMigration');
        } catch (MigrationPostconditionException $e) {
            $threwIdx = true;
        }
        $this->assert($threwIdx, '8.14 assertIndexExists threw MigrationPostconditionException for missing index');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 9: Rollback Failure Handling
    // ──────────────────────────────────────────────────────────────────────────
    protected function test9_RollbackFailureHandling(): void {
        echo "\n[Test 9: Rollback Failure Handling with Checked SQL]\n";

        $vm = $this->createIsolatedVersionManager('test9');
        $migrator = new Migrator($vm);

        // Migration that migrates up to 6.0.0, but down() has an SQL error
        $faultyDownMigration = new class extends AbstractMigration {
            public function getVersion(): string { return '6.0.0'; }
            public function up(): void {
                $this->executeSql("SELECT 1;");
            }
            public function down(): void {
                $this->executeSql("DROP TABLE BOGUS_SQL_SYNTAX_IN_ROLLBACK (;;");
            }
        };

        $migrator->registerMigration($faultyDownMigration);
        $migrator->run('6.0.0');

        $this->assert($vm->getCurrentVersion() === '6.0.0', '9.1 Initial migration 6.0.0 succeeded');

        $caught = null;
        try {
            $migrator->rollback();
        } catch (MigrationSqlException $e) {
            $caught = $e;
        } catch (Throwable $e) {
            $caught = $e;
        }

        $this->assert(
            $caught instanceof MigrationSqlException,
            '9.2 Faulty rollback threw MigrationSqlException',
            $caught ? $caught->getMessage() : 'No exception'
        );

        $this->assert(
            $vm->getCurrentVersion() === '6.0.0',
            '9.3 Version remained at 6.0.0 after failed rollback (not falsely decremented)'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 10: Production Migrations Verification (All 33 Registered Migrations)
    // ──────────────────────────────────────────────────────────────────────────
    protected function test10_ProductionMigrationsPostconditions(): void {
        echo "\n[Test 10: Production Migrations Postcondition Verification]\n";

        $registeredClasses = [
            \CNM\Dashboard\Database\Migrations\CreateCoreTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddTestAttemptDetailsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddTestSourceColumnMigration::class,
            \CNM\Dashboard\Database\Migrations\AddWeaknessRadarFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddMissionFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddReadinessFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPredictedRankFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPotentialRankFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddV3RealAnalyticsTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddV4AuthOnboardingMigration::class,
            \CNM\Dashboard\Database\Migrations\AddV5ShareTokenMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPhase6AManualDataEntryMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPhase6BStudySessionNotesMigration::class,
            \CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration::class,
            \CNM\Dashboard\Database\Migrations\AddDataConfidenceAndUnlockFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPhase7ManualTestFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPhase8RefocusTimerFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddMissionTraceabilityFieldsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddUniversalToolFrameworkTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddStudyPlannerTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\SeedBiologySubjectMigration::class,
            \CNM\Dashboard\Database\Migrations\AddPhase9XpAndFocusRecoveryMigration::class,
            \CNM\Dashboard\Database\Migrations\AddJourneyTimelineLedgerTableMigration::class,
            \CNM\Dashboard\Database\Migrations\AddRuntimeAndSnapshotTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddRuntimeHardeningTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddSprint1DashboardSnapshotColumnsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddSprint2DashboardSnapshotColumnsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddSprint3DashboardSnapshotColumnsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddBehaviourHistoryTableMigration::class,
            \CNM\Dashboard\Database\Migrations\AddMissingSprint3DashboardSnapshotColumnsMigration::class,
            \CNM\Dashboard\Database\Migrations\AddReviewQueueTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddMockAutopsyTablesMigration::class,
            \CNM\Dashboard\Database\Migrations\AddEntitlementsTablesMigration::class
        ];

        $this->assert(
            count($registeredClasses) === 33,
            '10.0 All 33 registered migrations accounted for in test verification'
        );

        $passedMigrations = 0;
        foreach ($registeredClasses as $idx => $cls) {
            $instance = new $cls();
            $caught = null;
            try {
                $instance->assertPostconditions();
                $passedMigrations++;
            } catch (Throwable $e) {
                $caught = $e;
            }

            $shortName = (new \ReflectionClass($cls))->getShortName();
            $num = $idx + 1;
            $this->assert(
                $caught === null,
                "10.{$num} {$shortName} ({$instance->getVersion()}) postconditions verified",
                $caught ? $caught->getMessage() : 'Postconditions verified'
            );
        }

        $this->assert(
            $passedMigrations === 33,
            '10.34 100% of registered production migrations (33/33) verified against current schema'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Test 11: Explicit Regressions (Sprint 0 Finding F8)
    // ──────────────────────────────────────────────────────────────────────────
    protected function test11_IsolatedRegressions(): void {
        echo "\n[Test 11: Explicit Regressions (Sprint 0 Finding F8)]\n";

        // Regression 1: Migration without verification rejected before execution
        $vm1 = $this->createIsolatedVersionManager('reg1_unverified');
        $migrator1 = new Migrator($vm1);
        $tracker1 = (object)['upCalled' => false];
        $unverified = new class($tracker1) implements MigrationInterface {
            private object $tracker;
            public function __construct(object $tracker) { $this->tracker = $tracker; }
            public function getVersion(): string { return '9.9.1'; }
            public function up(): void { $this->tracker->upCalled = true; }
            public function down(): void {}
        };
        $migrator1->registerMigration($unverified);

        $caught1 = null;
        try {
            $migrator1->run('9.9.1');
        } catch (MigrationException $e) {
            $caught1 = $e;
        } catch (Throwable $e) {
            $caught1 = $e;
        }

        $this->assert(
            $caught1 instanceof MigrationException && str_contains($caught1->getMessage(), 'mandatory verification is required'),
            '11.1 Migration without verification rejected before up() execution',
            $caught1 ? $caught1->getMessage() : 'No exception thrown'
        );
        $this->assert(
            !$tracker1->upCalled,
            '11.1b Unverified migration up() was strictly never executed'
        );
        $this->assert(
            $vm1->getCurrentVersion() === '0.0.0',
            '11.1c Schema version remained strictly at 0.0.0 on rejection'
        );

        // Regression 2: Failed SQL followed by successful SQL: no version advancement
        $vm2 = $this->createIsolatedVersionManager('reg2_fail_then_success');
        $migrator2 = new Migrator($vm2);
        $intermediateFailingMigration = new class extends AbstractMigration {
            public function getVersion(): string { return '9.9.2'; }
            public function up(): void {
                global $wpdb;
                // Query 1: Invalid syntax that fails and leaves error
                @$wpdb->query("CREATE TABLE THIS_IS_INVALID_SQL_SYNTAX_992 (;;;");
                // Query 2: Valid query that succeeds and in standard WP would overwrite $wpdb->last_error to ''
                $wpdb->query("SELECT 1");
            }
            public function down(): void {}
            public function assertPostconditions(): void {}
        };
        $migrator2->registerMigration($intermediateFailingMigration);

        $caught2 = null;
        try {
            $migrator2->run('9.9.2');
        } catch (MigrationSqlException $e) {
            $caught2 = $e;
        } catch (Throwable $e) {
            $caught2 = $e;
        }

        $this->assert(
            $caught2 instanceof MigrationSqlException,
            '11.2 Failed SQL followed by successful SQL caught as MigrationSqlException',
            $caught2 ? $caught2->getMessage() : 'Intermediate failure was masked by subsequent query!'
        );
        $this->assert(
            $vm2->getCurrentVersion() === '0.0.0',
            '11.2b Schema version was not advanced after intermediate SQL failure'
        );

        // Regression 3: Failed schema-version write: no success report or later migration
        $vm3Failing = new class('reg3') extends VersionManager {
            public function __construct(string $key) {
                parent::__construct('test_f8_fail_write_' . $key);
            }
            public function updateVersion(string $version): bool {
                return false; // Simulate DB write failure
            }
            public function getRawPersistedVersion(): ?string {
                return '0.0.0'; // Raw database never reflects target
            }
        };

        $migrator3 = new Migrator($vm3Failing);
        $tracker3 = (object)['mig3Executed' => false, 'mig4Executed' => false];

        $mig3 = new class($tracker3) extends AbstractMigration {
            private object $tracker;
            public function __construct(object $tracker) { parent::__construct(); $this->tracker = $tracker; }
            public function getVersion(): string { return '9.9.3'; }
            public function up(): void { $this->tracker->mig3Executed = true; }
            public function down(): void {}
            public function assertPostconditions(): void {}
        };

        $mig4 = new class($tracker3) extends AbstractMigration {
            private object $tracker;
            public function __construct(object $tracker) { parent::__construct(); $this->tracker = $tracker; }
            public function getVersion(): string { return '9.9.4'; }
            public function up(): void { $this->tracker->mig4Executed = true; }
            public function down(): void {}
            public function assertPostconditions(): void {}
        };

        $migrator3->registerMigration($mig3);
        $migrator3->registerMigration($mig4);

        $caught3 = null;
        try {
            $migrator3->run('9.9.4');
        } catch (MigrationException $e) {
            $caught3 = $e;
        } catch (Throwable $e) {
            $caught3 = $e;
        }

        $this->assert(
            $caught3 instanceof MigrationException && str_contains($caught3->getMessage(), 'persistence failed'),
            '11.3 Failed schema-version write threw MigrationException',
            $caught3 ? $caught3->getMessage() : 'Write failure ignored!'
        );
        $this->assert(
            $tracker3->mig3Executed === true,
            '11.3b First migration up() executed before version write'
        );
        $this->assert(
            $tracker3->mig4Executed === false,
            '11.3c Second migration was aborted (never executed) due to version persistence failure'
        );
        $this->assert(
            !in_array('9.9.3', $migrator3->getAppliedMigrations(), true),
            '11.3d Version 9.9.3 was NOT added to appliedMigrations'
        );
        $this->assert(
            $vm3Failing->getCurrentVersion() === '0.0.0',
            '11.3e Current version remained strictly at 0.0.0'
        );

        // Regression 4: Correctly named but non-unique/wrong-column entitlement index
        global $wpdb;
        $tblUq = $this->trackTable('test_f8_entitlement_idx');
        $wpdb->query("CREATE TABLE `{$tblUq}` (
            id bigint unsigned auto_increment primary key,
            student_id bigint unsigned not null,
            product_code varchar(64) not null,
            source varchar(32) not null,
            reference_id varchar(128) null,
            KEY uq_student_product_source_ref (student_id, product_code)
        )");

        $inspector = new SchemaInspector();

        // 4a: Non-unique check
        $nonUniqueCaught = null;
        try {
            $inspector->assertIndexDefinition($tblUq, 'uq_student_product_source_ref', [
                'unique' => true,
                'columns' => ['student_id', 'product_code']
            ]);
        } catch (MigrationPostconditionException $e) {
            $nonUniqueCaught = $e;
        }

        $this->assert(
            $nonUniqueCaught instanceof MigrationPostconditionException && str_contains($nonUniqueCaught->getMessage(), 'expected UNIQUE'),
            '11.4a Index with matching name but non-unique definition threw MigrationPostconditionException',
            $nonUniqueCaught ? $nonUniqueCaught->getMessage() : 'Non-unique index falsely passed!'
        );

        // 4b: Wrong column sequence check
        $wrongColsCaught = null;
        try {
            $inspector->assertIndexDefinition($tblUq, 'uq_student_product_source_ref', [
                'unique' => false,
                'columns' => ['student_id', 'product_code', 'source', 'reference_id']
            ]);
        } catch (MigrationPostconditionException $e) {
            $wrongColsCaught = $e;
        }

        $this->assert(
            $wrongColsCaught instanceof MigrationPostconditionException && str_contains($wrongColsCaught->getMessage(), 'columns'),
            '11.4b Index with matching name but wrong column sequence threw MigrationPostconditionException',
            $wrongColsCaught ? $wrongColsCaught->getMessage() : 'Wrong columns falsely passed!'
        );

        // Regression 5: Existing required column with incompatible definition
        $tblCol = $this->trackTable('test_f8_col_def');
        $wpdb->query("CREATE TABLE `{$tblCol}` (
            id bigint unsigned auto_increment primary key,
            status varchar(10) null default 'active'
        )");

        $colCaught = null;
        try {
            $inspector->assertColumnDefinition($tblCol, 'status', [
                'type' => 'varchar(32)',
                'nullable' => false,
                'default' => 'active'
            ]);
        } catch (MigrationPostconditionException $e) {
            $colCaught = $e;
        }

        $this->assert(
            $colCaught instanceof MigrationPostconditionException,
            '11.5 Existing required column with incompatible definition threw MigrationPostconditionException',
            $colCaught ? $colCaught->getMessage() : 'Incompatible column falsely passed!'
        );
        $this->assert(
            $colCaught && (str_contains($colCaught->getMessage(), 'type') || str_contains($colCaught->getMessage(), 'nullability')),
            '11.5b Postcondition exception details identify exact column definition incompatibility',
            $colCaught ? $colCaught->getMessage() : ''
        );

        // Regression 6: Failed constituent dbDelta statement followed by successful one
        $tblDelta1 = $this->trackTable('test_f8_delta_fail');
        $tblDelta2 = $this->trackTable('test_f8_delta_ok');

        $multiSql = "CREATE TABLE `{$tblDelta1}` MALFORMED SYNTAX BOGUS (;;
CREATE TABLE `{$tblDelta2}` ( id bigint not null auto_increment, primary key (id) );";

        $vmDelta = $this->createIsolatedVersionManager('reg_delta');
        $migratorDelta = new Migrator($vmDelta);

        $deltaMigration = new class extends AbstractMigration {
            public string $deltaSql = '';
            public function getVersion(): string { return '9.9.6'; }
            public function up(): void {
                $this->executeDelta($this->deltaSql);
            }
            public function down(): void {}
            public function assertPostconditions(): void {}
        };
        $deltaMigration->deltaSql = $multiSql;
        $migratorDelta->registerMigration($deltaMigration);

        $deltaCaught = null;
        try {
            $migratorDelta->run('9.9.6');
        } catch (MigrationSqlException $e) {
            $deltaCaught = $e;
        } catch (Throwable $e) {
            $deltaCaught = $e;
        }

        $this->assert(
            $deltaCaught instanceof MigrationSqlException,
            '11.6 Failed constituent dbDelta statement caught as MigrationSqlException',
            $deltaCaught ? $deltaCaught->getMessage() : 'Constituent dbDelta failure was missed!'
        );
        $this->assert(
            $vmDelta->getCurrentVersion() === '0.0.0',
            '11.6b Schema version was not advanced after constituent dbDelta query failure'
        );
        $this->assert(
            !in_array('9.9.6', $migratorDelta->getAppliedMigrations(), true),
            '11.6c Failed dbDelta migration was not added to applied migrations'
        );
    }
}

// Execute the test suite
$test = new F8VerifiedMigrationsTest();
$test->runAll();
