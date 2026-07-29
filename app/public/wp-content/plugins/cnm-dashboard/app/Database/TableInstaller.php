<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\App\Container;

/**
 * Database Table Installer orchestrating plugin activation setup.
 */
class TableInstaller {
    /**
     * Install / upgrade database schemas.
     *
     * @return void
     */
    public static function install(): void {
        try {
            // 1. Load WordPress upgrade utilities
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }

            // 2. Resolve components from Container or instantiate them directly
            $container = Container::getInstance();
            
            // If Application hasn't registered dependencies yet (e.g. during activation), register them
            if (!$container->has(VersionManager::class)) {
                $container->singleton(VersionManager::class, function() {
                    return new VersionManager();
                });
            }
            if (!$container->has(Migrator::class)) {
                $container->singleton(Migrator::class, function($c) {
                    return new Migrator($c->make(VersionManager::class));
                });
            }

            $versionManager = $container->make(VersionManager::class);
            $migrator = $container->make(Migrator::class);

            // Register core migrations and updates
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\CreateCoreTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddTestAttemptDetailsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddTestSourceColumnMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddWeaknessRadarFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissionFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddReadinessFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPredictedRankFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPotentialRankFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV3RealAnalyticsTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV4AuthOnboardingMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV5ShareTokenMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase6AManualDataEntryMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase6BStudySessionNotesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddDataConfidenceAndUnlockFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase7ManualTestFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase8RefocusTimerFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissionTraceabilityFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddUniversalToolFrameworkTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddStudyPlannerTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\SeedBiologySubjectMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase9XpAndFocusRecoveryMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddJourneyTimelineLedgerTableMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddRuntimeAndSnapshotTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddRuntimeHardeningTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint1DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint2DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint3DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddBehaviourHistoryTableMigration());

            // Run migrations to target version
            $targetVersion = '7.0.0';
            if ($versionManager->needsUpgrade($targetVersion)) {
                $migrator->run($targetVersion);
            }
        } catch (\Exception $e) {
            error_log('CNM Database Installer Error: ' . $e->getMessage());
        }
    }
}
