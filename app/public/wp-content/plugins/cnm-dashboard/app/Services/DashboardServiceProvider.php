<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\App\ServiceProvider;
use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\Contracts\BrainDumpServiceInterface;
use CNM\Dashboard\Contracts\WeaknessRadarServiceInterface;
use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\Services\ReadinessService;
use CNM\Dashboard\Services\MissionService;
use CNM\Dashboard\Services\BrainDumpService;
use CNM\Dashboard\Services\WeaknessRadarService;
use CNM\Dashboard\Services\NotificationService;
use CNM\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Services\Charts\ChartRenderer;

use CNM\Dashboard\Services\StudyActivityService;

/**
 * Service provider binding contracts and registering dashboard singletons.
 */
class DashboardServiceProvider extends ServiceProvider {
    /**
     * Register core bindings in the container.
     *
     * @return void
     */
    public function register(): void {
        // Map interfaces to real services
        $this->container->singleton(ReadinessServiceInterface::class, ReadinessService::class);
        $this->container->singleton(MissionServiceInterface::class, MissionService::class);
        $this->container->singleton(BrainDumpServiceInterface::class, BrainDumpService::class);
        $this->container->singleton(WeaknessRadarServiceInterface::class, WeaknessRadarService::class);
        $this->container->singleton(NotificationServiceInterface::class, NotificationService::class);
        $this->container->singleton(StudyActivityService::class, function() {
            return new StudyActivityService();
        });
        $this->container->singleton(XPService::class, function() {
            return new XPService();
        });
        $this->container->singleton(BlueprintReadModelService::class, function($container) {
            return new BlueprintReadModelService(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class)
            );
        });
        $this->container->singleton(\CNM\Dashboard\Database\ReviewQueueRepository::class, function() {
            return new \CNM\Dashboard\Database\ReviewQueueRepository();
        });
        $this->container->singleton(\CNM\Dashboard\Database\MockAutopsyRepository::class, function() {
            return new \CNM\Dashboard\Database\MockAutopsyRepository();
        });
        $this->container->singleton(\CNM\Dashboard\Database\EntitlementRepository::class, function() {
            return new \CNM\Dashboard\Database\EntitlementRepository();
        });
        $this->container->singleton(\CNM\Dashboard\Services\Auth\EntitlementReconciliationService::class, function($container) {
            return new \CNM\Dashboard\Services\Auth\EntitlementReconciliationService(
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class)
            );
        });

        // Map core components
        $this->container->singleton(DashboardRepository::class, function() {
            return new DashboardRepository();
        });

        $this->container->singleton(DashboardAssembler::class, function() {
            return new DashboardAssembler();
        });

        $this->container->singleton(ChartRenderer::class, function() {
            return new ChartRenderer();
        });

        $this->container->singleton(DashboardAggregator::class, function($container) {
            return new DashboardAggregator(
                $container->make(ReadinessServiceInterface::class),
                $container->make(MissionServiceInterface::class),
                $container->make(BrainDumpServiceInterface::class),
                $container->make(WeaknessRadarServiceInterface::class),
                $container->make(NotificationServiceInterface::class)
            );
        });

        $this->container->singleton(DashboardService::class, function($container) {
            return new DashboardService(
                $container->make(DashboardAggregator::class),
                $container->make(DashboardAssembler::class),
                $container->make(DashboardRepository::class)
            );
        });
    }

    /**
     * Boot dashboard utilities.
     *
     * @return void
     */
    public function boot(): void {
        //
    }
}
