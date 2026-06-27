<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\Contracts\MigrationInterface;
use Exception;

/**
 * Database Migration Framework managing schema updates sequentially.
 */
class Migrator {
    /**
     * The VersionManager instance.
     *
     * @var VersionManager
     */
    protected VersionManager $versionManager;

    /**
     * Registered migrations array.
     *
     * @var array
     */
    protected array $migrations = [];

    /**
     * Constructor.
     *
     * @param VersionManager $versionManager
     */
    public function __construct(VersionManager $versionManager) {
        $this->versionManager = $versionManager;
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
     * Run all pending migrations up to the target version.
     *
     * @param string $targetVersion
     * @return void
     * @throws Exception
     */
    public function run(string $targetVersion): void {
        $currentVersion = $this->versionManager->getCurrentVersion();
        
        foreach ($this->migrations as $version => $migration) {
            if (version_compare($version, $currentVersion, '>') && version_compare($version, $targetVersion, '<=')) {
                try {
                    $migration->up();
                    $this->versionManager->updateVersion($version);
                    error_log("CNM Migrator: Successfully migrated to version [{$version}].");
                } catch (Exception $e) {
                    error_log("CNM Migrator Error: Migration to [{$version}] failed: " . $e->getMessage());
                    throw $e;
                }
            }
        }
    }

    /**
     * Rollback the last executed migration.
     *
     * @return void
     * @throws Exception
     */
    public function rollback(): void {
        $currentVersion = $this->versionManager->getCurrentVersion();
        
        // Sort migrations descending to find the last one
        $versions = array_keys($this->migrations);
        usort($versions, function($a, $b) {
            return version_compare($b, $a); // Descending sort
        });

        foreach ($versions as $version) {
            if (version_compare($version, $currentVersion, '===')) {
                $migration = $this->migrations[$version];
                try {
                    $migration->down();
                    // Set version to the previous available version or 0.0.0
                    $prevVersion = '0.0.0';
                    foreach (array_reverse($versions) as $v) {
                        if (version_compare($v, $version, '<')) {
                            $prevVersion = $v;
                            break;
                        }
                    }
                    $this->versionManager->updateVersion($prevVersion);
                    error_log("CNM Migrator: Successfully rolled back version [{$version}].");
                    return;
                } catch (Exception $e) {
                    error_log("CNM Migrator Error: Rollback of [{$version}] failed: " . $e->getMessage());
                    throw $e;
                }
            }
        }
    }
}
