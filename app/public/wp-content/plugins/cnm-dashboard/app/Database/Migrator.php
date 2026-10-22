<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Contracts\MigrationInterface;
use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\Exceptions\MigrationException;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;
use Exception;
use Throwable;
use wpdb;

/**
 * Database Migration Framework managing schema updates sequentially
 * with mandatory verification, checked SQL execution across all constituent statements,
 * strict schema postconditions, and verified persistence.
 */
class Migrator {
    /**
     * The VersionManager instance.
     *
     * @var VersionManager
     */
    protected VersionManager $versionManager;

    /**
     * The SchemaInspector instance.
     *
     * @var SchemaInspector
     */
    protected SchemaInspector $schemaInspector;

    /**
     * The WordPress database abstraction instance.
     *
     * @var wpdb
     */
    protected wpdb $wpdb;

    /**
     * Registered migrations array, keyed by version string.
     *
     * @var array<string, MigrationInterface>
     */
    protected array $migrations = [];

    /**
     * List of versions successfully applied in the most recent run().
     *
     * @var array<string>
     */
    protected array $appliedVersions = [];

    /**
     * Details of the last migration failure, if any.
     *
     * @var array|null
     */
    protected ?array $lastFailedMigration = null;

    /**
     * Constructor.
     *
     * @param VersionManager       $versionManager
     * @param SchemaInspector|null $schemaInspector
     * @param wpdb|null            $wpdb
     */
    public function __construct(
        VersionManager $versionManager,
        ?SchemaInspector $schemaInspector = null,
        ?wpdb $wpdb = null
    ) {
        $this->versionManager = $versionManager;

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        $this->schemaInspector = $schemaInspector ?? new SchemaInspector($this->wpdb);
    }

    /**
     * Get the SchemaInspector instance.
     */
    public function getSchemaInspector(): SchemaInspector {
        return $this->schemaInspector;
    }

    /**
     * Get the VersionManager instance.
     */
    public function getVersionManager(): VersionManager {
        return $this->versionManager;
    }

    /**
     * Register a migration class instance.
     *
     * @param MigrationInterface $migration
     * @return void
     */
    public function registerMigration(MigrationInterface $migration): void {
        $this->migrations[$migration->getVersion()] = $migration;
        uksort($this->migrations, 'version_compare');
    }

    /**
     * Get all registered migrations.
     *
     * @return array<string, MigrationInterface>
     */
    public function getRegisteredMigrations(): array {
        return $this->migrations;
    }

    /**
     * Get migrations pending execution up to an optional target version.
     *
     * @param string|null $targetVersion
     * @return array<string, MigrationInterface>
     */
    public function getPendingMigrations(?string $targetVersion = null): array {
        $currentVersion = $this->versionManager->getCurrentVersion();
        $pending = [];

        foreach ($this->migrations as $version => $migration) {
            $isHigher = version_compare($version, $currentVersion, '>');
            $isWithinTarget = $targetVersion === null || version_compare($version, $targetVersion, '<=');

            if ($isHigher && $isWithinTarget) {
                $pending[$version] = $migration;
            }
        }

        return $pending;
    }

    /**
     * Get versions applied during the last run.
     *
     * @return array<string>
     */
    public function getAppliedMigrations(): array {
        return $this->appliedVersions;
    }

    /**
     * Get structured details of the last failed migration.
     *
     * @return array|null
     */
    public function getLastFailedMigration(): ?array {
        return $this->lastFailedMigration;
    }

    /**
     * Run all pending migrations up to the target version.
     *
     * Guarantees:
     * 1. Mandatory verification: unsupported migrations without verification are rejected before up() execution.
     * 2. Comprehensive checked SQL: intermediate query failures (even if masked by a later query) cause immediate halt.
     * 3. Strict postconditions: required tables, columns (with definitions), indexes (with uniqueness and column ordering),
     *    and constraints must be verified before version advancement.
     * 4. Verified persistence: recorded schema version is verified directly from raw database storage before
     *    advancing local currentVersion, executing later migrations, or logging success.
     * 5. Safe recovery: partial DDL commits from MySQL are accommodated without corrupting retry logic.
     *
     * @param string $targetVersion
     * @return array<string> List of successfully migrated versions.
     * @throws MigrationException
     */
    public function run(string $targetVersion): array {
        $this->appliedVersions = [];
        $this->lastFailedMigration = null;

        $currentVersion = $this->versionManager->getCurrentVersion();

        foreach ($this->migrations as $version => $migration) {
            if (version_compare($version, $currentVersion, '>') && version_compare($version, $targetVersion, '<=')) {
                $migrationClass = get_class($migration);

                // 1. Mandatory verification: Reject unsupported migrations BEFORE up() method executes
                if (!($migration instanceof VerifiedMigrationInterface)) {
                    $errorMsg = "Migration [{$version}] ({$migrationClass}) is unsupported: mandatory verification is required. All migrations must implement VerifiedMigrationInterface.";
                    $this->lastFailedMigration = [
                        'version' => $version,
                        'class' => $migrationClass,
                        'message' => $errorMsg,
                        'exception_type' => MigrationException::class,
                        'uncommitted_current_version' => $currentVersion,
                    ];
                    error_log("CNM Migrator Error: {$errorMsg}");
                    throw new MigrationException($errorMsg, $version, $migrationClass);
                }

                // Setup query-level error interception to catch intermediate failures
                global $EZSQL_ERROR;
                $ezsqlCountBefore = is_array($EZSQL_ERROR) ? count($EZSQL_ERROR) : 0;
                $capturedQueryErrors = [];

                $filter = function($query) use (&$capturedQueryErrors) {
                    if (!empty($this->wpdb->last_error)) {
                        $lastQuery = $this->wpdb->last_query ?: '';
                        $lastError = $this->wpdb->last_error;
                        if (AbstractMigration::isExpectedDeltaProbeError($lastQuery, $lastError)) {
                            AbstractMigration::markDeltaProbeQuery($lastQuery);
                        } else {
                            $capturedQueryErrors[] = [
                                'query' => $lastQuery,
                                'error' => $lastError,
                            ];
                        }
                    }
                    return $query;
                };

                add_filter('query', $filter);

                try {
                    $this->wpdb->last_error = '';

                    // 2. Execute migration forward schema updates
                    $migration->up();

                    // Check if final query or any intermediate query failed
                    if (!empty($this->wpdb->last_error)) {
                        $lastQuery = $this->wpdb->last_query ?: '';
                        $lastError = $this->wpdb->last_error;
                        if (AbstractMigration::isExpectedDeltaProbeError($lastQuery, $lastError)) {
                            AbstractMigration::markDeltaProbeQuery($lastQuery);
                        } else {
                            $capturedQueryErrors[] = [
                                'query' => $lastQuery,
                                'error' => $lastError,
                            ];
                        }
                    }

                    if (is_array($EZSQL_ERROR) && count($EZSQL_ERROR) > $ezsqlCountBefore) {
                        for ($i = $ezsqlCountBefore; $i < count($EZSQL_ERROR); $i++) {
                            $entry = $EZSQL_ERROR[$i];
                            $entryQuery = $entry['query'] ?? 'unknown';
                            $entryError = $entry['error_str'] ?? 'unknown';
                            if (AbstractMigration::isExpectedDeltaProbeError($entryQuery, $entryError)) {
                                AbstractMigration::markDeltaProbeQuery($entryQuery);
                            } else {
                                $capturedQueryErrors[] = [
                                    'query' => $entryQuery,
                                    'error' => $entryError,
                                ];
                            }
                        }
                    }

                    if (!empty($capturedQueryErrors)) {
                        $firstErr = $capturedQueryErrors[0];
                        throw new MigrationSqlException(
                            "Database SQL execution error during migration [{$version}] ({$migrationClass}): {$firstErr['error']} on query: {$firstErr['query']}",
                            $version,
                            $migrationClass,
                            $firstErr['query'],
                            $firstErr['error']
                        );
                    }

                    // 3. Verify explicit schema and data postconditions
                    $migration->assertPostconditions();

                    // 4. Verify raw database persistence BEFORE advancing state or logging success
                    $persisted = $this->versionManager->updateVersion($version);
                    $rawPersisted = $this->versionManager->getRawPersistedVersion();

                    if (!$persisted || $rawPersisted !== $version) {
                        throw new MigrationException(
                            "Schema-version persistence failed for migration [{$version}] ({$migrationClass}): target version was not written to raw database storage.",
                            $version,
                            $migrationClass
                        );
                    }

                    // Only advance state after verified persistence
                    $this->appliedVersions[] = $version;
                    $currentVersion = $version;

                    error_log("CNM Migrator: Successfully migrated to version [{$version}].");
                } catch (Throwable $e) {
                    $this->lastFailedMigration = [
                        'version' => $version,
                        'class' => $migrationClass,
                        'message' => $e->getMessage(),
                        'exception_type' => get_class($e),
                        'uncommitted_current_version' => $currentVersion,
                    ];

                    error_log("CNM Migrator Error: Migration to [{$version}] ({$migrationClass}) failed: " . $e->getMessage());

                    if ($e instanceof MigrationException) {
                        throw $e;
                    }

                    throw new MigrationException(
                        "Migration to [{$version}] ({$migrationClass}) failed: " . $e->getMessage(),
                        $version,
                        $migrationClass,
                        null,
                        null,
                        0,
                        $e
                    );
                } finally {
                    remove_filter('query', $filter);
                    AbstractMigration::resetDeltaProbeScope();
                }
            }
        }

        return $this->appliedVersions;
    }

    /**
     * Rollback the last executed migration.
     *
     * @return void
     * @throws Exception
     */
    public function rollback(): void {
        $currentVersion = $this->versionManager->getCurrentVersion();

        $versions = array_keys($this->migrations);
        usort($versions, function($a, $b) {
            return version_compare($b, $a);
        });

        foreach ($versions as $version) {
            if (version_compare($version, $currentVersion, '=')) {
                $migration = $this->migrations[$version];
                $migrationClass = get_class($migration);

                try {
                    $this->wpdb->last_error = '';
                    $migration->down();

                    if (!empty($this->wpdb->last_error)) {
                        throw new MigrationSqlException(
                            "Unchecked SQL error during rollback of [{$version}] ({$migrationClass}): " . $this->wpdb->last_error,
                            $version,
                            $migrationClass,
                            null,
                            $this->wpdb->last_error
                        );
                    }

                    $prevVersion = '0.0.0';
                    foreach (array_reverse($versions) as $v) {
                        if (version_compare($v, $version, '<')) {
                            $prevVersion = $v;
                            break;
                        }
                    }

                    $persisted = $this->versionManager->updateVersion($prevVersion);
                    $raw = $this->versionManager->getRawPersistedVersion();

                    if (!$persisted || $raw !== $prevVersion) {
                        throw new MigrationException(
                            "Schema-version persistence failed during rollback of [{$version}] to [{$prevVersion}].",
                            $version,
                            $migrationClass
                        );
                    }

                    error_log("CNM Migrator: Successfully rolled back version [{$version}] to [{$prevVersion}].");
                    return;
                } catch (Throwable $e) {
                    error_log("CNM Migrator Error: Rollback of [{$version}] ({$migrationClass}) failed: " . $e->getMessage());

                    if ($e instanceof MigrationException) {
                        throw $e;
                    }

                    throw new MigrationException(
                        "Rollback of [{$version}] ({$migrationClass}) failed: " . $e->getMessage(),
                        $version,
                        $migrationClass,
                        null,
                        null,
                        0,
                        $e
                    );
                }
            }
        }
    }
}
