<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository;
use CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankCalculator;
use CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankAggregator;
use CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankService;
use CNM\Dashboard\Modules\PredictedRankEngine\Controllers\PredictedRankController;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Contracts\EventDispatcherInterface;

/**
 * Module bootstrap descriptor for Predicted Rank calculations.
 */
class PredictedRankModule extends AbstractModule {
    /**
     * Get unique module identifier name.
     *
     * @return string
     */
    public function getName(): string {
        return 'predicted-rank';
    }

    /**
     * Register singletons in container.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(PredictedRankRepository::class, function() {
            return new PredictedRankRepository();
        });

        // Bind Calculator
        $this->container->singleton(PredictedRankCalculator::class, function($container) {
            return new PredictedRankCalculator($container->make(PredictedRankRepository::class));
        });

        // Bind Aggregator
        $this->container->singleton(PredictedRankAggregator::class, function($container) {
            return new PredictedRankAggregator($container->make(PredictedRankRepository::class));
        });

        // Bind Service
        $this->container->singleton(PredictedRankService::class, function($container) {
            return new PredictedRankService(
                $container->make(PredictedRankRepository::class),
                $container->make(PredictedRankCalculator::class),
                $container->make(EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(PredictedRankController::class, function($container) {
            return new PredictedRankController(
                $container->make(PredictedRankService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
        });
    }

    /**
     * Boot routes and event listener cascades.
     *
     * @return void
     */
    public function boot(): void {
        // 1. Register REST endpoints
        $router = $this->container->make(Router::class);
        $router->get('/rank', PredictedRankController::class . '@getRank');

        // 2. Register ReadinessRecalculated event listener cascade
        $dispatcher = $this->container->make(EventDispatcherInterface::class);
        $service = $this->container->make(PredictedRankService::class);

        $dispatcher->addListener('ReadinessRecalculated', function($event) use ($service) {
            $studentId = $event->getStudentId();
            if ($studentId > 0) {
                try {
                    $service->recalculateRank($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Predicted Rank Engine Cascade Hook Error: " . $e->getMessage());
                }
            }
        });
    }
}
