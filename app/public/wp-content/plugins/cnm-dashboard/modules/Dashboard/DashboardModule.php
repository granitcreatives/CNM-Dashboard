<?php
namespace CNM\Dashboard\Modules\Dashboard;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Contracts\CacheInterface;

/**
 * Module bootstrap descriptor for the unified Student Dashboard.
 */
class DashboardModule extends AbstractModule {
    /**
     * Get unique name.
     *
     * @return string
     */
    public function getName(): string {
        return 'dashboard';
    }

    /**
     * Get list of module dependencies.
     *
     * @return array
     */
    public function getDependencies(): array {
        return ['readiness-engine', 'predicted-rank', 'potential-rank', 'mission-engine', 'weakness-radar'];
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(DashboardRepository::class, function() {
            return new DashboardRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class, function() {
            return new \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository();
        });

        // Bind Aggregator Service
        $this->container->singleton(DashboardAggregatorService::class, function($container) {
            return new DashboardAggregatorService(
                $container->make(DashboardRepository::class),
                $container->make(CacheInterface::class),
                $container->make(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class)
            );
        });

        // Bind Controller
        $this->container->singleton(DashboardController::class, function($container) {
            return new DashboardController(
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthenticationManager::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(DashboardAggregatorService::class),
                $container->make(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class)
            );
        });
    }

    /**
     * Boot hooks and register event listener invalidations.
     *
     * @return void
     */
    public function boot(): void {
        $dispatcher = $this->container->make(EventDispatcherInterface::class);
        $cache = $this->container->make(CacheInterface::class);

        // Core listener to delete DTO from cache on calculation updates
        $invalidateHandler = function($event) use ($cache) {
            $studentId = $event->getStudentId();
            if ($studentId > 0) {
                $cache->delete("dashboard:{$studentId}");
            }
        };

        $events = [
            'ReadinessRecalculated',
            'RankPredicted',
            'PotentialRankPredicted',
            'MissionCompleted',
            'MissionGenerated',
            'WeaknessDetected',
            'WeaknessUpdated',
            'WeaknessResolved',
        ];

        foreach ($events as $eventName) {
            $dispatcher->addListener($eventName, $invalidateHandler);
        }

        // Register Brain Dump Submission API route
        $router = $this->container->make(\CNM\Dashboard\Routing\Router::class);
        $router->post('/dashboard/braindump', DashboardController::class . '@submitBrainDump');
        $router->post('/dashboard/focus', DashboardController::class . '@logFocusSession');
    }
}
