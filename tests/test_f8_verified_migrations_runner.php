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
use CNM\Dashboard\Database\Migrations\AddV5ShareTokenMigration;
use CNM\Dashboard\Database\Migrations\AddPhase6AManualDataEntryMigration;
use CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration;
use CNM\Dashboard\Database\Migrations\AddReviewQueueTablesMigration;
use CNM\Dashboard\Database\Migrations\AddMockAutopsyTablesMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;
use CNM\Dashboard\Database\Migrations\AddEntitlementsTablesMigration;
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
            $this->test12_ActualProductionMigrationsOnIsolatedSchema();
            $this->test13_CriticalSchemaDefinitionAssertions();
            $this->test14_ShiftSeedDataMigrationOnIsolatedFixtures();
            $this->test15_AuditIndexHelperSignatures();
            $this->test16_RecoveryToolIsolatedProofs();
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
    public function test12_ActualProductionMigrationsOnIsolatedSchema(): void {
        echo "\n[Test 12: Actual Production Migration Execution Through Migrator::run() on Isolated Schemas]\n";
        global $wpdb;

        $isoPrefix = 'wp_test_iso_' . $this->runId . '_';

        // 1. AddV5ShareTokenMigration (4.0.0) through Migrator::run()
        $parentStudentTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_parent_student_mappings');
        $wpdb->query("DROP TABLE IF EXISTS `{$parentStudentTable}`");
        $wpdb->query("CREATE TABLE `{$parentStudentTable}` (
            mapping_id bigint unsigned auto_increment primary key,
            student_id bigint unsigned not null,
            parent_id bigint unsigned not null,
            relationship_type varchar(50) not null default 'parent'
        )");
        $wpdb->query("INSERT INTO `{$parentStudentTable}` (student_id, parent_id, relationship_type) VALUES (101, 201, 'father'), (102, 202, 'mother')");

        $origPrefix = $wpdb->prefix;
        $wpdb->prefix = $isoPrefix;

        try {
            $vmV5 = $this->createIsolatedVersionManager('iso_v5_' . $this->runId);
            $migratorV5 = new Migrator($vmV5, null, $wpdb);
            $v5Migration = new AddV5ShareTokenMigration($wpdb);
            $migratorV5->registerMigration($v5Migration);

            // Fresh execution THROUGH Migrator::run()
            $appliedV5 = $migratorV5->run('4.0.0');

            $this->assert(
                $appliedV5 === ['4.0.0'],
                '12.1a AddV5ShareTokenMigration successfully applied through Migrator::run() (applied: 4.0.0)'
            );
            $this->assert(
                $vmV5->getRawPersistedVersion() === '4.0.0',
                '12.1b Raw database storage verified persisted version 4.0.0'
            );

            // Verify using SHOW INDEX
            $idxRows = $wpdb->get_results("SHOW INDEX FROM `{$parentStudentTable}` WHERE Key_name = 'uq_share_token'", ARRAY_A);
            $this->assert(
                !empty($idxRows),
                '12.1c AddV5ShareTokenMigration created uq_share_token index on isolated table'
            );
            $this->assert(
                !empty($idxRows) && (int)$idxRows[0]['Non_unique'] === 0,
                '12.1d uq_share_token has Non_unique=0 (strictly UNIQUE)',
                $idxRows ? "Non_unique: {$idxRows[0]['Non_unique']}" : ''
            );
            $this->assert(
                !empty($idxRows) && $idxRows[0]['Column_name'] === 'share_token',
                '12.1e uq_share_token indexes column `share_token`',
                $idxRows ? "Column_name: {$idxRows[0]['Column_name']}" : ''
            );

            // Verify backfilled tokens
            $tokens = $wpdb->get_results("SELECT mapping_id, share_token FROM `{$parentStudentTable}`", ARRAY_A);
            $this->assert(
                count($tokens) === 2 && !empty($tokens[0]['share_token']) && !empty($tokens[1]['share_token']),
                '12.1f share_token values backfilled for existing rows'
            );
            $this->assert(
                $tokens[0]['share_token'] !== $tokens[1]['share_token'] && strlen($tokens[0]['share_token']) === 48,
                '12.1g Generated tokens are distinct 48-char random hex values'
            );

            // Postconditions verified through Migrator
            $postPassed = false;
            try {
                $v5Migration->assertPostconditions();
                $postPassed = true;
            } catch (Throwable $e) {
                $postPassed = false;
            }
            $this->assert($postPassed, '12.1h AddV5ShareTokenMigration postconditions verified on isolated table');

            // Safe retry through Migrator::run()
            $vmV5Retry = $this->createIsolatedVersionManager('iso_v5_retry_' . $this->runId);
            $migratorV5Retry = new Migrator($vmV5Retry, null, $wpdb);
            $migratorV5Retry->registerMigration(new AddV5ShareTokenMigration($wpdb));
            $retryApplied = $migratorV5Retry->run('4.0.0');
            $this->assert(
                $retryApplied === ['4.0.0'],
                '12.1i Safe retry through Migrator::run() completed idempotently without duplicate key error'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }

        // 2. AddPhase6AManualDataEntryMigration (5.0.0) through Migrator::run()
        // Note: cnm_rewire_logs and cnm_rise_logs DO NOT EXIST YET (previously absent tables created via executeDelta)
        $scoresTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_test_scores');
        $focusTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_focus_sessions');
        $dumpsTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_brain_dump_logs');
        $rewireTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_rewire_logs');
        $riseTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_rise_logs');

        $wpdb->query("DROP TABLE IF EXISTS `{$scoresTable}`, `{$focusTable}`, `{$dumpsTable}`, `{$rewireTable}`, `{$riseTable}`");
        $wpdb->query("CREATE TABLE `{$scoresTable}` (
            score_id int auto_increment primary key,
            student_id bigint not null,
            marks decimal(5,2) null
        )");
        $wpdb->query("CREATE TABLE `{$focusTable}` (
            session_id int auto_increment primary key,
            student_id bigint not null
        )");
        $wpdb->query("CREATE TABLE `{$dumpsTable}` (
            log_id int auto_increment primary key,
            student_id bigint not null
        )");

        $wpdb->prefix = $isoPrefix;
        try {
            $vmP6 = $this->createIsolatedVersionManager('iso_p6_' . $this->runId);
            $migratorP6 = new Migrator($vmP6, null, $wpdb);
            $p6Migration = new AddPhase6AManualDataEntryMigration($wpdb);
            $migratorP6->registerMigration($p6Migration);

            // Fresh execution THROUGH Migrator::run() - proves outer Migrator::run() does NOT collect expected missing-table probes
            $appliedP6 = $migratorP6->run('5.0.0');

            $this->assert(
                $appliedP6 === ['5.0.0'],
                '12.2a AddPhase6AManualDataEntryMigration applied through Migrator::run() without collecting dbDelta missing-table probes'
            );
            $this->assert(
                $vmP6->getRawPersistedVersion() === '5.0.0',
                '12.2b Raw database storage verified persisted version 5.0.0'
            );

            // Verify using SHOW INDEX
            $scoreIdx = $wpdb->get_results("SHOW INDEX FROM `{$scoresTable}` WHERE Key_name = 'idx_is_manual'", ARRAY_A);
            $this->assert(
                !empty($scoreIdx),
                '12.2c AddPhase6AManualDataEntryMigration created idx_is_manual index on test scores table'
            );
            $this->assert(
                !empty($scoreIdx) && (int)$scoreIdx[0]['Non_unique'] === 1,
                '12.2d idx_is_manual has Non_unique=1 (standard INDEX)',
                $scoreIdx ? "Non_unique: {$scoreIdx[0]['Non_unique']}" : ''
            );
            $this->assert(
                !empty($scoreIdx) && $scoreIdx[0]['Column_name'] === 'is_manual',
                '12.2e idx_is_manual indexes column `is_manual`',
                $scoreIdx ? "Column_name: {$scoreIdx[0]['Column_name']}" : ''
            );

            // Verify previously absent tables were created by executeDelta through Migrator::run()
            $this->assert(
                $wpdb->get_var("SHOW TABLES LIKE '{$rewireTable}'") === $rewireTable,
                '12.2f Previously absent table cnm_rewire_logs created successfully by executeDelta through Migrator::run()'
            );
            $this->assert(
                $wpdb->get_var("SHOW TABLES LIKE '{$riseTable}'") === $riseTable,
                '12.2g Previously absent table cnm_rise_logs created successfully by executeDelta through Migrator::run()'
            );

            // Verify postconditions
            $p6PostPassed = false;
            try {
                $p6Migration->assertPostconditions();
                $p6PostPassed = true;
            } catch (Throwable $e) {
                $p6PostPassed = false;
            }
            $this->assert($p6PostPassed, '12.2h AddPhase6AManualDataEntryMigration postconditions verified on isolated schema');

            // Safe retry through Migrator::run()
            $vmP6Retry = $this->createIsolatedVersionManager('iso_p6_retry_' . $this->runId);
            $migratorP6Retry = new Migrator($vmP6Retry, null, $wpdb);
            $migratorP6Retry->registerMigration(new AddPhase6AManualDataEntryMigration($wpdb));
            $p6RetryApplied = $migratorP6Retry->run('5.0.0');
            $this->assert(
                $p6RetryApplied === ['5.0.0'],
                '12.2i Safe retry through Migrator::run() completed idempotently without duplicate column or key error'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }
    }

    public function test13_CriticalSchemaDefinitionAssertions(): void {
        echo "\n[Test 13: Critical Production Schema Definition Assertions]\n";
        global $wpdb;

        $inspector = new SchemaInspector($wpdb);

        // 1. Review Queue Item uniqueness constraint failure
        $tblItemBad = $this->trackTable('test_f8_rq_item_nonunique');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblItemBad}`");
        $wpdb->query("CREATE TABLE `{$tblItemBad}` (
            id bigint unsigned auto_increment primary key,
            item_uid varchar(64) not null,
            KEY uq_item_uid (item_uid)
        )");
        $itemCaught = null;
        try {
            $inspector->assertIndexDefinition($tblItemBad, 'uq_item_uid', [
                'unique' => true,
                'columns' => ['item_uid']
            ]);
        } catch (MigrationPostconditionException $e) {
            $itemCaught = $e;
        }
        $this->assert(
            $itemCaught instanceof MigrationPostconditionException,
            '13.1 Non-unique uq_item_uid index on review items fails postcondition verification',
            $itemCaught ? $itemCaught->getMessage() : ''
        );

        // 2. Review Queue Submission uniqueness constraint failure
        $tblSubBad = $this->trackTable('test_f8_rq_sub_wrongcol');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblSubBad}`");
        $wpdb->query("CREATE TABLE `{$tblSubBad}` (
            id bigint unsigned auto_increment primary key,
            submission_id varchar(64) not null,
            student_id bigint unsigned not null,
            UNIQUE KEY uq_submission_id (student_id)
        )");
        $subCaught = null;
        try {
            $inspector->assertIndexDefinition($tblSubBad, 'uq_submission_id', [
                'unique' => true,
                'columns' => ['submission_id']
            ]);
        } catch (MigrationPostconditionException $e) {
            $subCaught = $e;
        }
        $this->assert(
            $subCaught instanceof MigrationPostconditionException,
            '13.2 Wrong-column uq_submission_id index on review history fails postcondition verification',
            $subCaught ? $subCaught->getMessage() : ''
        );

        // 3. Review Queue required write column definition failure
        $tblColBad = $this->trackTable('test_f8_rq_interval_bad');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblColBad}`");
        $wpdb->query("CREATE TABLE `{$tblColBad}` (
            id bigint unsigned auto_increment primary key,
            interval_index varchar(32) null
        )");
        $rqColCaught = null;
        try {
            $inspector->assertColumnDefinition($tblColBad, 'interval_index', [
                'type' => 'int',
                'nullable' => false,
                'default' => '0'
            ]);
        } catch (MigrationPostconditionException $e) {
            $rqColCaught = $e;
        }
        $this->assert(
            $rqColCaught instanceof MigrationPostconditionException,
            '13.3 Incompatible interval_index column definition on review items fails verification',
            $rqColCaught ? $rqColCaught->getMessage() : ''
        );

        // 4. Mock Autopsy autopsy_uid uniqueness constraint failure
        $tblAutoBad = $this->trackTable('test_f8_ma_uid_nonunique');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblAutoBad}`");
        $wpdb->query("CREATE TABLE `{$tblAutoBad}` (
            id bigint unsigned auto_increment primary key,
            autopsy_uid varchar(64) not null,
            KEY uq_autopsy_uid (autopsy_uid)
        )");
        $autoCaught = null;
        try {
            $inspector->assertIndexDefinition($tblAutoBad, 'uq_autopsy_uid', [
                'unique' => true,
                'columns' => ['autopsy_uid']
            ]);
        } catch (MigrationPostconditionException $e) {
            $autoCaught = $e;
        }
        $this->assert(
            $autoCaught instanceof MigrationPostconditionException,
            '13.4 Non-unique uq_autopsy_uid index on mock autopsies fails postcondition verification',
            $autoCaught ? $autoCaught->getMessage() : ''
        );

        // 5. Mock Autopsy composite student_score uniqueness failure
        $tblScoreBad = $this->trackTable('test_f8_ma_score_wrongcols');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblScoreBad}`");
        $wpdb->query("CREATE TABLE `{$tblScoreBad}` (
            id bigint unsigned auto_increment primary key,
            student_id bigint unsigned not null,
            score_id int not null,
            UNIQUE KEY uq_student_score (student_id)
        )");
        $scoreCaught = null;
        try {
            $inspector->assertIndexDefinition($tblScoreBad, 'uq_student_score', [
                'unique' => true,
                'columns' => ['student_id', 'score_id']
            ]);
        } catch (MigrationPostconditionException $e) {
            $scoreCaught = $e;
        }
        $this->assert(
            $scoreCaught instanceof MigrationPostconditionException,
            '13.5 Truncated columns on uq_student_score index fails postcondition verification',
            $scoreCaught ? $scoreCaught->getMessage() : ''
        );

        // 6. Mock Autopsy write column definition failure
        $tblOutBad = $this->trackTable('test_f8_ma_outcome_bad');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblOutBad}`");
        $wpdb->query("CREATE TABLE `{$tblOutBad}` (
            id bigint unsigned auto_increment primary key,
            outcome varchar(10) null default 'incorrect'
        )");
        $outCaught = null;
        try {
            $inspector->assertColumnDefinition($tblOutBad, 'outcome', [
                'type' => 'varchar(32)',
                'nullable' => false,
                'default' => 'incorrect'
            ]);
        } catch (MigrationPostconditionException $e) {
            $outCaught = $e;
        }
        $this->assert(
            $outCaught instanceof MigrationPostconditionException,
            '13.6 Incompatible outcome column definition on mock autopsy items fails verification',
            $outCaught ? $outCaught->getMessage() : ''
        );
    }

    public function test14_ShiftSeedDataMigrationOnIsolatedFixtures(): void {
        echo "\n[Test 14: ShiftSeedDataMigration Disabled Non-Empty Writes & Empty Manifest Safety]\n";
        global $wpdb;

        $origPrefix = $wpdb->prefix;

        // 1. Proof 1: Default manifest is strictly empty array ([])
        $shiftDef = new ShiftSeedDataMigration($wpdb);
        $this->assert(
            $shiftDef->getSeedManifest() === [],
            '14.1 ShiftSeedDataMigration default manifest is strictly empty array ([])'
        );
        $this->assert(
            ShiftSeedDataMigration::DEFAULT_SEED_MANIFEST === [],
            '14.2 DEFAULT_SEED_MANIFEST constant is strictly empty array ([])'
        );

        // 2. Proof 2: Empty installation succeeds on empty tables (valid no-op through Migrator::run())
        $emptyPrefix = 'wp_test_shift_emp_' . $this->runId . '_';
        $tblEmpScores = $this->trackTable('test_shift_emp_' . $this->runId . '_cnm_test_scores');
        $tblEmpFocus = $this->trackTable('test_shift_emp_' . $this->runId . '_cnm_focus_sessions');
        $tblEmpMissions = $this->trackTable('test_shift_emp_' . $this->runId . '_cnm_daily_missions');

        $wpdb->query("DROP TABLE IF EXISTS `{$tblEmpScores}`, `{$tblEmpFocus}`, `{$tblEmpMissions}`");
        $wpdb->query("CREATE TABLE `{$tblEmpScores}` (score_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblEmpFocus}` (session_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblEmpMissions}` (mission_id int auto_increment primary key, student_id bigint not null)");

        $wpdb->prefix = $emptyPrefix;
        try {
            $vmEmpty = $this->createIsolatedVersionManager('shift_empty_' . $this->runId);
            $migratorEmpty = new Migrator($vmEmpty, null, $wpdb);
            $migratorEmpty->registerMigration(new ShiftSeedDataMigration($wpdb));

            $appliedEmpty = $migratorEmpty->run('5.2.0');
            $this->assert(
                $appliedEmpty === ['5.2.0'],
                '14.3 Empty installation succeeds: empty tables are a valid no-op through Migrator::run()'
            );
            $this->assert(
                $vmEmpty->getRawPersistedVersion() === '5.2.0',
                '14.4 Raw persisted version updated to 5.2.0 for empty installation'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }

        // 3. Proof 3: Default execution leaves all student records completely unchanged
        $defPrefix = 'wp_test_shift_def_' . $this->runId . '_';
        $tblDefScores = $this->trackTable('test_shift_def_' . $this->runId . '_cnm_test_scores');
        $tblDefFocus = $this->trackTable('test_shift_def_' . $this->runId . '_cnm_focus_sessions');
        $tblDefMissions = $this->trackTable('test_shift_def_' . $this->runId . '_cnm_daily_missions');

        $wpdb->query("DROP TABLE IF EXISTS `{$tblDefScores}`, `{$tblDefFocus}`, `{$tblDefMissions}`");
        $wpdb->query("CREATE TABLE `{$tblDefScores}` (score_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblDefFocus}` (session_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblDefMissions}` (mission_id int auto_increment primary key, student_id bigint not null)");

        // Insert student records: unregistered mock IDs 3, 4, 5 and registered student 95
        $wpdb->query("INSERT INTO `{$tblDefScores}` (student_id) VALUES (3), (4), (5), (95)");
        $wpdb->query("INSERT INTO `{$tblDefFocus}` (student_id) VALUES (3), (4), (95)");
        $wpdb->query("INSERT INTO `{$tblDefMissions}` (student_id) VALUES (3), (4)");

        $wpdb->prefix = $defPrefix;
        try {
            $vmDef = $this->createIsolatedVersionManager('shift_def_' . $this->runId);
            $migratorDef = new Migrator($vmDef, null, $wpdb);
            $shiftPop = new ShiftSeedDataMigration($wpdb);
            $migratorDef->registerMigration($shiftPop);

            $appliedPop = $migratorDef->run('5.2.0');
            $this->assert(
                $appliedPop === ['5.2.0'],
                '14.5 Populated tables migration succeeds through Migrator::run() with default empty manifest'
            );

            // Assert that all student records remain strictly untouched
            $scoresAfter = array_map('intval', $wpdb->get_col("SELECT student_id FROM `{$tblDefScores}` ORDER BY student_id ASC"));
            $focusAfter = array_map('intval', $wpdb->get_col("SELECT student_id FROM `{$tblDefFocus}` ORDER BY student_id ASC"));
            $missionsAfter = array_map('intval', $wpdb->get_col("SELECT student_id FROM `{$tblDefMissions}` ORDER BY student_id ASC"));

            $this->assert(
                $scoresAfter === [3, 4, 5, 95],
                '14.6 Unregistered IDs 3, 4, 5 and registered student 95 remain strictly unchanged in scores table',
                'Scores IDs: ' . implode(', ', $scoresAfter)
            );
            $this->assert(
                $focusAfter === [3, 4, 95],
                '14.7 Records in focus table remain strictly unchanged under default manifest',
                'Focus IDs: ' . implode(', ', $focusAfter)
            );
            $this->assert(
                $missionsAfter === [3, 4],
                '14.8 Records in missions table remain strictly unchanged under default manifest',
                'Missions IDs: ' . implode(', ', $missionsAfter)
            );

            // Postconditions pass cleanly with empty manifest
            $defPostPassed = false;
            try {
                $shiftPop->assertPostconditions();
                $defPostPassed = true;
            } catch (Throwable $e) {
                $defPostPassed = false;
            }
            $this->assert($defPostPassed, '14.9 assertPostconditions() passes cleanly with default manifest');
        } finally {
            $wpdb->prefix = $origPrefix;
        }

        // 4. Proof 4: Non-empty manifest execution is disabled and fails before any writes
        $nonEmptyPrefix = 'wp_test_shift_nonemp_' . $this->runId . '_';
        $tblNonEmpScores = $this->trackTable('test_shift_nonemp_' . $this->runId . '_cnm_test_scores');
        $tblNonEmpFocus = $this->trackTable('test_shift_nonemp_' . $this->runId . '_cnm_focus_sessions');
        $tblNonEmpMissions = $this->trackTable('test_shift_nonemp_' . $this->runId . '_cnm_daily_missions');

        $wpdb->query("DROP TABLE IF EXISTS `{$tblNonEmpScores}`, `{$tblNonEmpFocus}`, `{$tblNonEmpMissions}`");
        $wpdb->query("CREATE TABLE `{$tblNonEmpScores}` (score_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblNonEmpFocus}` (session_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblNonEmpMissions}` (mission_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("INSERT INTO `{$tblNonEmpScores}` (student_id) VALUES (888)");

        $wpdb->prefix = $nonEmptyPrefix;
        try {
            $shiftNonEmp = new ShiftSeedDataMigration($wpdb, [888]);

            // Direct up() call
            $upCaught = null;
            try {
                $shiftNonEmp->up();
            } catch (MigrationException $e) {
                $upCaught = $e;
            }
            $this->assert(
                $upCaught instanceof MigrationException && str_contains($upCaught->getMessage(), 'Non-empty seed manifest migration is disabled for safety'),
                '14.10 Direct up() with non-empty manifest throws MigrationException before any writes',
                $upCaught ? $upCaught->getMessage() : 'No exception thrown'
            );

            // Verify table was NOT modified
            $valAfterUp = (int)$wpdb->get_var("SELECT student_id FROM `{$tblNonEmpScores}`");
            $this->assert(
                $valAfterUp === 888,
                '14.11 Zero writes occurred on direct up() failure (student_id remains 888, not shifted)'
            );

            // Attempt via Migrator::run()
            $vmNonEmp = $this->createIsolatedVersionManager('shift_nonemp_' . $this->runId);
            $vmNonEmp->updateVersion('0.0.0');
            $migratorNonEmp = new Migrator($vmNonEmp, null, $wpdb);
            $migratorNonEmp->registerMigration($shiftNonEmp);

            $migCaught = null;
            try {
                $migratorNonEmp->run('5.2.0');
            } catch (MigrationException $e) {
                $migCaught = $e;
            }
            $this->assert(
                $migCaught instanceof MigrationException,
                '14.12 Migrator::run() with non-empty manifest fails closed with MigrationException'
            );
            $this->assert(
                $vmNonEmp->getCurrentVersion() === '0.0.0',
                '14.13 Version remains strictly unchanged at 0.0.0 when non-empty manifest migration fails'
            );
            $this->assert(
                $vmNonEmp->getRawPersistedVersion() === '0.0.0',
                '14.14 Raw persisted version remains 0.0.0 when non-empty manifest migration fails'
            );
            $this->assert(
                (int)$wpdb->get_var("SELECT student_id FROM `{$tblNonEmpScores}`") === 888,
                '14.15 Database record strictly preserved at 888 after Migrator::run() failure'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }

        // 5. Proof 5: Non-empty manifest assertPostconditions() throws MigrationPostconditionException
        $postCaught = null;
        try {
            $shiftNonEmp = new ShiftSeedDataMigration($wpdb, [888]);
            $shiftNonEmp->assertPostconditions();
        } catch (MigrationPostconditionException $e) {
            $postCaught = $e;
        }
        $this->assert(
            $postCaught instanceof MigrationPostconditionException && str_contains($postCaught->getMessage(), 'Postcondition validation for non-empty seed manifest is disabled'),
            '14.16 assertPostconditions() with non-empty manifest throws MigrationPostconditionException',
            $postCaught ? $postCaught->getMessage() : 'No exception thrown'
        );

        // 6. Proof 6: Automatic reversal (down) is disabled for safety and throws MigrationException before any writes
        $downEmptyCaught = null;
        try {
            $shiftEmpty = new ShiftSeedDataMigration($wpdb);
            $shiftEmpty->down();
        } catch (MigrationException $e) {
            $downEmptyCaught = $e;
        }
        $this->assert(
            $downEmptyCaught instanceof MigrationException && str_contains($downEmptyCaught->getMessage(), 'Automatic reversal of ShiftSeedDataMigration is disabled for safety'),
            '14.17 down() on empty manifest throws MigrationException before any writes',
            $downEmptyCaught ? $downEmptyCaught->getMessage() : 'No exception thrown'
        );

        $downNonEmptyCaught = null;
        try {
            $shiftNonEmp = new ShiftSeedDataMigration($wpdb, [888]);
            $shiftNonEmp->down();
        } catch (MigrationException $e) {
            $downNonEmptyCaught = $e;
        }
        $this->assert(
            $downNonEmptyCaught instanceof MigrationException && str_contains($downNonEmptyCaught->getMessage(), 'Automatic reversal of ShiftSeedDataMigration is disabled for safety'),
            '14.18 down() on non-empty manifest throws MigrationException before any writes',
            $downNonEmptyCaught ? $downNonEmptyCaught->getMessage() : 'No exception thrown'
        );
    }

    public function test15_AuditIndexHelperSignatures(): void {
        echo "\n[Test 15: Index Helper Signature Audit & Parameter Verification]\n";

        $pluginDir = defined('CNM_DASHBOARD_PLUGIN_DIR') ? CNM_DASHBOARD_PLUGIN_DIR : (dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard/');

        // Audit AddV5ShareTokenMigration.php
        $v5File = $pluginDir . 'app/Database/Migrations/AddV5ShareTokenMigration.php';
        $v5Content = file_get_contents($v5File);
        $v5Matches = [];
        preg_match('/addIndexIfNotExists\s*\((.*?)\);/s', $v5Content, $v5Matches);
        $v5Args = isset($v5Matches[1]) ? array_map('trim', explode(',', $v5Matches[1])) : [];
        $this->assert(
            count($v5Args) === 4,
            '15.1 AddV5ShareTokenMigration calls addIndexIfNotExists with exactly 4 parameters'
        );
        $this->assert(
            isset($v5Args[2]) && trim($v5Args[2], "'\" ") === 'UNIQUE',
            '15.2 AddV5ShareTokenMigration passes indexType "UNIQUE" as 3rd argument',
            $v5Args[2] ?? ''
        );
        $this->assert(
            isset($v5Args[3]) && trim($v5Args[3], "'\" ") === 'share_token',
            '15.3 AddV5ShareTokenMigration passes columns "share_token" as 4th argument',
            $v5Args[3] ?? ''
        );

        // Audit AddPhase6AManualDataEntryMigration.php
        $p6File = $pluginDir . 'app/Database/Migrations/AddPhase6AManualDataEntryMigration.php';
        $p6Content = file_get_contents($p6File);
        $p6Matches = [];
        preg_match('/addIndexIfNotExists\s*\((.*?)\);/s', $p6Content, $p6Matches);
        $p6Args = isset($p6Matches[1]) ? array_map('trim', explode(',', $p6Matches[1])) : [];
        $this->assert(
            count($p6Args) === 4,
            '15.4 AddPhase6AManualDataEntryMigration calls addIndexIfNotExists with exactly 4 parameters'
        );
        $this->assert(
            isset($p6Args[2]) && trim($p6Args[2], "'\" ") === 'INDEX',
            '15.5 AddPhase6AManualDataEntryMigration passes indexType "INDEX" as 3rd argument',
            $p6Args[2] ?? ''
        );
        $this->assert(
            isset($p6Args[3]) && trim($p6Args[3], "'\" ") === 'is_manual',
            '15.6 AddPhase6AManualDataEntryMigration passes columns "is_manual" as 4th argument',
            $p6Args[3] ?? ''
        );

        // Test AbstractMigration helper logic directly
        global $wpdb;
        $testTbl = $this->trackTable('test_f8_idx_sig_check');
        $wpdb->query("DROP TABLE IF EXISTS `{$testTbl}`");
        $wpdb->query("CREATE TABLE `{$testTbl}` (id bigint unsigned auto_increment primary key, col_a varchar(50) null, col_b int not null)");

        $dummyMig = new class($wpdb) extends AbstractMigration {
            public function getVersion(): string { return '9.9.9'; }
            public function up(): void {}
            public function down(): void {}
            public function assertPostconditions(): void {}
        };

        // Add UNIQUE index with bare column
        $dummyMig->addIndexIfNotExists($testTbl, 'uq_col_a', 'UNIQUE', 'col_a');
        $idxA = $wpdb->get_results("SHOW INDEX FROM `{$testTbl}` WHERE Key_name = 'uq_col_a'", ARRAY_A);
        $this->assert(
            !empty($idxA) && (int)$idxA[0]['Non_unique'] === 0 && $idxA[0]['Column_name'] === 'col_a',
            '15.7 addIndexIfNotExists produces UNIQUE index for type="UNIQUE" with column="col_a"'
        );

        // Add regular INDEX with bare column
        $dummyMig->addIndexIfNotExists($testTbl, 'idx_col_b', 'INDEX', 'col_b');
        $idxB = $wpdb->get_results("SHOW INDEX FROM `{$testTbl}` WHERE Key_name = 'idx_col_b'", ARRAY_A);
        $this->assert(
            !empty($idxB) && (int)$idxB[0]['Non_unique'] === 1 && $idxB[0]['Column_name'] === 'col_b',
            '15.8 addIndexIfNotExists produces non-unique INDEX for type="INDEX" with column="col_b"'
        );

        // Re-adding existing index returns false safely (no-op)
        $reAddA = $dummyMig->addIndexIfNotExists($testTbl, 'uq_col_a', 'UNIQUE', 'col_a');
        $this->assert(
            $reAddA === false,
            '15.9 addIndexIfNotExists returns false on existing index (safe idempotent no-op)'
        );
    }

    public function test16_RecoveryToolIsolatedProofs(): void {
        echo "\n[Test 16: Hardened Atomic Recovery Tool Isolated Fixture Tests]\n";
        global $wpdb;

        require_once dirname(__DIR__) . '/scratch/restore_345.php';

        $tool = new RecoveryTool345($wpdb);

        // 1. Proof 1: Environment restrictions enforce CLI execution and documented local database
        $envPassed = false;
        try {
            $tool->enforceEnvironmentRestrictions(false);
            $envPassed = true;
        } catch (Throwable $e) {
            $envPassed = false;
        }
        $this->assert($envPassed, '16.1 Execution environment verified: CLI, DB_NAME=local, localhost, prefix=wp_');

        // 2. Proof 2: Backup JSON integrity verification (SHA-256 and 6-row inventory)
        $backupData = $tool->loadAndVerifyBackup();
        $this->assert(
            isset($backupData['readiness']) && count($backupData['readiness']) === 3 &&
            isset($backupData['rank']) && count($backupData['rank']) === 3,
            '16.2 Backup file integrity verified (SHA-256 matched, exactly 3 readiness and 3 rank rows loaded)'
        );

        // Setup isolated fixture tables matching real schema
        $isoReadiness = $this->trackTable('test_restore_readiness_' . $this->runId);
        $isoRank = $this->trackTable('test_restore_rank_' . $this->runId);

        $wpdb->query("DROP TABLE IF EXISTS `{$isoReadiness}`, `{$isoRank}`");
        $wpdb->query("CREATE TABLE `{$isoReadiness}` LIKE `{$wpdb->prefix}cnm_readiness_states`");
        $wpdb->query("CREATE TABLE `{$isoRank}` LIKE `{$wpdb->prefix}cnm_rank_states`");

        // 3. Proof 3: Storage engine verification (InnoDB verified, non-transactional engine refused)
        $enginePassed = false;
        try {
            $tool->verifyTransactionalStorageEngine($isoReadiness, $isoRank);
            $enginePassed = true;
        } catch (Throwable $e) {
            $enginePassed = false;
        }
        $this->assert($enginePassed, '16.3 Transactional engine (InnoDB) verified on both isolated tables');

        // Test non-transactional engine refusal
        $isoMyISAM = $this->trackTable('test_restore_myisam_' . $this->runId);
        $wpdb->query("DROP TABLE IF EXISTS `{$isoMyISAM}`");
        $wpdb->query("CREATE TABLE `{$isoMyISAM}` LIKE `{$wpdb->prefix}cnm_readiness_states`");
        $wpdb->query("ALTER TABLE `{$isoMyISAM}` ENGINE=MyISAM");

        $myisamCaught = null;
        try {
            $tool->verifyTransactionalStorageEngine($isoMyISAM, $isoRank);
        } catch (RuntimeException $e) {
            $myisamCaught = $e;
        }
        $this->assert(
            $myisamCaught instanceof RuntimeException && str_contains($myisamCaught->getMessage(), 'does not support atomic transactions'),
            '16.4 Non-transactional engine (MyISAM) is strictly refused before any transaction',
            $myisamCaught ? $myisamCaught->getMessage() : ''
        );

        // 4. Proof 4: Dry-run mode previews and validates without performing any writes
        $dryRes = $tool->execute(false, [
            'allow_test_bypass' => true,
            'readiness_table' => $isoReadiness,
            'rank_table' => $isoRank
        ]);
        $this->assert(
            $dryRes['status'] === 'dry_run_clean' && (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 0,
            '16.5 Dry-run mode returns clean status and performs zero database writes'
        );

        // 5. Proof 5: Conflict pre-check detects existing student records and refuses overwrite
        $wpdb->query("INSERT INTO `{$isoReadiness}` (student_id) VALUES (3)");
        $conflictCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank
            ]);
        } catch (RuntimeException $e) {
            $conflictCaught = $e;
        }
        $this->assert(
            $conflictCaught instanceof RuntimeException && str_contains($conflictCaught->getMessage(), 'CONFLICT: Existing student records found. Overwrite is strictly refused'),
            '16.6 Existing student record conflict detected; overwrite is strictly refused before transaction',
            $conflictCaught ? $conflictCaught->getMessage() : ''
        );
        // Clear conflicting row
        $wpdb->query("TRUNCATE TABLE `{$isoReadiness}`");

        // 6. Proof 6: Transaction-start failure aborts before ANY inserts
        $startFailCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => ['simulate_start_failure' => true]
            ]);
        } catch (RuntimeException $e) {
            $startFailCaught = $e;
        }
        $this->assert(
            $startFailCaught instanceof RuntimeException && str_contains($startFailCaught->getMessage(), 'START TRANSACTION failed') && str_contains($startFailCaught->getMessage(), 'Aborting before any inserts'),
            '16.7 Transaction-start failure aborts before any inserts',
            $startFailCaught ? $startFailCaught->getMessage() : ''
        );
        $this->assert(
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 0 &&
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoRank}`") === 0,
            '16.8 Target tables remain completely empty when START TRANSACTION fails'
        );

        // 7. Proof 7: Insert failure triggers rollback and leaves target tables completely empty
        $insertFailCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => ['simulate_insert_readiness_failure' => 4]
            ]);
        } catch (RuntimeException $e) {
            $insertFailCaught = $e;
        }
        $this->assert(
            $insertFailCaught instanceof RuntimeException && str_contains($insertFailCaught->getMessage(), 'Simulated insert failure on readiness for student 4'),
            '16.9 Insert failure caught during transaction',
            $insertFailCaught ? $insertFailCaught->getMessage() : ''
        );
        $this->assert(
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 0 &&
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoRank}`") === 0,
            '16.10 Transaction rollback confirmed: zero rows committed after insert failure'
        );

        // 8. Proof 8: Commit failure triggers rollback and leaves target tables completely empty
        $commitFailCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => ['simulate_commit_failure' => true]
            ]);
        } catch (RuntimeException $e) {
            $commitFailCaught = $e;
        }
        $this->assert(
            $commitFailCaught instanceof RuntimeException && str_contains($commitFailCaught->getMessage(), 'COMMIT failed: Simulated deadlock / commit failure. Transaction rolled back.'),
            '16.11 Commit failure caught and reported as rolled back',
            $commitFailCaught ? $commitFailCaught->getMessage() : ''
        );
        $this->assert(
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 0 &&
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoRank}`") === 0,
            '16.12 Transaction rollback confirmed: zero rows committed after commit failure'
        );

        // Proof 8b: Inserted-value mismatch rejected INSIDE transaction before commit, triggers rollback, leaves 0 rows
        $preCommitMismatchCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => ['simulate_pre_commit_mismatch' => true]
            ]);
        } catch (RuntimeException $e) {
            $preCommitMismatchCaught = $e;
        }
        $this->assert(
            $preCommitMismatchCaught instanceof RuntimeException &&
            str_contains($preCommitMismatchCaught->getMessage(), 'mismatch') &&
            str_contains($preCommitMismatchCaught->getMessage(), 'Transaction rolled back'),
            '16.12b Pre-commit inserted-value mismatch rejected before commit and triggers rollback',
            $preCommitMismatchCaught ? $preCommitMismatchCaught->getMessage() : ''
        );
        $this->assert(
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 0 &&
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoRank}`") === 0,
            '16.12c Target tables remain completely empty after pre-commit mismatch rollback'
        );

        // Proof 8c: Rollback failure reports failure and uncertain transaction state
        $rollbackFailCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => [
                    'simulate_insert_readiness_failure' => 4,
                    'simulate_rollback_failure' => true
                ]
            ]);
        } catch (RuntimeException $e) {
            $rollbackFailCaught = $e;
        }
        $this->assert(
            $rollbackFailCaught instanceof RuntimeException &&
            str_contains($rollbackFailCaught->getMessage(), 'ROLLBACK failed') &&
            str_contains($rollbackFailCaught->getMessage(), 'Transaction state is uncertain'),
            '16.12d Rollback failure reported with uncertain transaction state',
            $rollbackFailCaught ? $rollbackFailCaught->getMessage() : ''
        );
        // Clean up test tables after simulated rollback failure
        $wpdb->query("TRUNCATE TABLE `{$isoReadiness}`");
        $wpdb->query("TRUNCATE TABLE `{$isoRank}`");

        // 9. Proof 9: Successful restoration with checked atomic commit and fresh post-commit read
        $successRes = $tool->execute(true, [
            'allow_test_bypass' => true,
            'readiness_table' => $isoReadiness,
            'rank_table' => $isoRank
        ]);
        $this->assert(
            $successRes['status'] === 'success' && $successRes['verified_post_commit'] === true &&
            $successRes['verified_pre_commit'] === true &&
            $successRes['restored_readiness'] === 3 && $successRes['restored_rank'] === 3,
            '16.13 Successful atomic restoration reported with fresh post-commit verification'
        );

        // Query database directly to confirm row persistence
        $readinessIds = array_map('intval', $wpdb->get_col("SELECT student_id FROM `{$isoReadiness}` ORDER BY student_id ASC"));
        $rankIds = array_map('intval', $wpdb->get_col("SELECT student_id FROM `{$isoRank}` ORDER BY student_id ASC"));
        $this->assert(
            $readinessIds === [3, 4, 5] && $rankIds === [3, 4, 5],
            '16.14 Exactly 6 rows persisted in isolated database tables for student IDs 3, 4, and 5'
        );

        // Proof 9b: Post-commit verification failure accurately reported as "committed; verification failed" without claiming rollback
        $wpdb->query("TRUNCATE TABLE `{$isoReadiness}`");
        $wpdb->query("TRUNCATE TABLE `{$isoRank}`");

        $postCommitFailCaught = null;
        try {
            $tool->execute(true, [
                'allow_test_bypass' => true,
                'readiness_table' => $isoReadiness,
                'rank_table' => $isoRank,
                'test_hooks' => ['simulate_post_commit_verification_failure' => true]
            ]);
        } catch (RuntimeException $e) {
            $postCommitFailCaught = $e;
        }
        $this->assert(
            $postCommitFailCaught instanceof RuntimeException &&
            str_contains($postCommitFailCaught->getMessage(), 'committed; verification failed') &&
            !str_contains($postCommitFailCaught->getMessage(), 'Transaction rolled back'),
            '16.14b Post-commit verification failure reported as committed; verification failed without implying rollback',
            $postCommitFailCaught ? $postCommitFailCaught->getMessage() : ''
        );
        $this->assert(
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`") === 3 &&
            (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$isoRank}`") === 3,
            '16.14c Target tables retain committed rows after post-commit verification failure (proves commit succeeded)',
            'Readiness: ' . $wpdb->get_var("SELECT COUNT(*) FROM `{$isoReadiness}`")
        );
        // Clean up test tables for remaining tests
        $wpdb->query("TRUNCATE TABLE `{$isoReadiness}`");
        $wpdb->query("TRUNCATE TABLE `{$isoRank}`");

        // 10. Proof 10: Strict NULL versus empty-string distinction during post-restoration verification
        // Case A: Expected strict NULL, but actual is empty string -> must fail verification
        $nullMismatchCaught = null;
        try {
            $expected = [['student_id' => 3, 'stress_level' => null]];
            $actual = [['student_id' => 3, 'stress_level' => '']];
            $tool->verifyExactRowMatching($expected, $actual, 'test_tbl');
        } catch (RuntimeException $e) {
            $nullMismatchCaught = $e;
        }
        $this->assert(
            $nullMismatchCaught instanceof RuntimeException && str_contains($nullMismatchCaught->getMessage(), 'expected strict NULL, got \'\''),
            '16.15 Strict NULL vs empty string: expected NULL but found empty string fails verification',
            $nullMismatchCaught ? $nullMismatchCaught->getMessage() : ''
        );

        // Case B: Expected string, but actual is NULL -> must fail verification
        $stringMismatchCaught = null;
        try {
            $expected = [['student_id' => 3, 'stress_level' => 'Low']];
            $actual = [['student_id' => 3, 'stress_level' => null]];
            $tool->verifyExactRowMatching($expected, $actual, 'test_tbl');
        } catch (RuntimeException $e) {
            $stringMismatchCaught = $e;
        }
        $this->assert(
            $stringMismatchCaught instanceof RuntimeException && str_contains($stringMismatchCaught->getMessage(), 'got strict NULL'),
            '16.16 Strict NULL vs empty string: expected string but found NULL fails verification',
            $stringMismatchCaught ? $stringMismatchCaught->getMessage() : ''
        );

        // Case C: Value mismatch fails verification
        $valMismatchCaught = null;
        try {
            $expected = [['student_id' => 3, 'readiness_score' => '0']];
            $actual = [['student_id' => 3, 'readiness_score' => '10']];
            $tool->verifyExactRowMatching($expected, $actual, 'test_tbl');
        } catch (RuntimeException $e) {
            $valMismatchCaught = $e;
        }
        $this->assert(
            $valMismatchCaught instanceof RuntimeException && str_contains($valMismatchCaught->getMessage(), 'expected \'0\', got \'10\''),
            '16.17 Value mismatch between backup and actual post-commit row fails verification',
            $valMismatchCaught ? $valMismatchCaught->getMessage() : ''
        );
    }
}

// Execute the test suite
$test = new F8VerifiedMigrationsTest();
$test->runAll();
