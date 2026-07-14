<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\App\ServiceProvider;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\App\Cache\TransientCache;
use CNM\Dashboard\App\Events\EventDispatcher;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Database\Migrator;

/**
 * Service Provider for Database, Caching, and Event Dispatcher.
 */
class DatabaseServiceProvider extends ServiceProvider {
    /**
     * Register database and telemetry foundation services.
     *
     * @return void
     */
    public function register(): void {
        // Bind Version Manager
        $this->container->singleton(VersionManager::class, function() {
            return new VersionManager();
        });

        // Bind Migration Manager
        $this->container->singleton(Migrator::class, function($container) {
            $migrator = new Migrator($container->make(VersionManager::class));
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
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase7ManualTestFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase8RefocusTimerFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissionTraceabilityFieldsMigration());
            return $migrator;
        });

        // Bind Cache Abstraction
        $this->container->singleton(CacheInterface::class, function() {
            return new TransientCache();
        });

        // Bind Event Dispatcher Abstraction
        $this->container->singleton(EventDispatcherInterface::class, function() {
            return new EventDispatcher();
        });
    }

    /**
     * Boot hooks if necessary.
     *
     * @return void
     */
    public function boot(): void {
        // Hook points for telemetry actions or migration triggers
    }
}
