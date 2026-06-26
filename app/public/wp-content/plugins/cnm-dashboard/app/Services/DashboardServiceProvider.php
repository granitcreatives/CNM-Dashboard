<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\App\ServiceProvider;
use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\Contracts\BrainDumpServiceInterface;
use CNM\Dashboard\Contracts\WeaknessRadarServiceInterface;
use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\Services\Temp\TempReadinessService;
use CNM\Dashboard\Services\Temp\TempMissionService;
use CNM\Dashboard\Services\Temp\TempBrainDumpService;
use CNM\Dashboard\Services\Temp\TempWeaknessRadarService;
use CNM\Dashboard\Services\Temp\TempNotificationService;
use CNM\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Services\Charts\ChartRenderer;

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
        // Map interfaces to temporary services
        $this->container->singleton(ReadinessServiceInterface::class, TempReadinessService::class);
        $this->container->singleton(MissionServiceInterface::class, TempMissionService::class);
        $this->container->singleton(BrainDumpServiceInterface::class, TempBrainDumpService::class);
        $this->container->singleton(WeaknessRadarServiceInterface::class, TempWeaknessRadarService::class);
        $this->container->singleton(NotificationServiceInterface::class, TempNotificationService::class);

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
