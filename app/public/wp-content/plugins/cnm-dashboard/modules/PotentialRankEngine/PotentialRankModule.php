<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\PotentialRankEngine\Database\PotentialRankRepository;
use CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankCalculator;
use CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankService;
use CNM\Dashboard\Modules\PotentialRankEngine\Controllers\PotentialRankController;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Contracts\EventDispatcherInterface;

/**
 * Module bootstrap descriptor for Potential Rank Engine.
 */
class PotentialRankModule extends AbstractModule {
    /**
     * Module identifier name.
     *
     * @return string
     */
    public function getName(): string {
        return 'potential-rank';
    }

    /**
     * Register singletons in container.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(PotentialRankRepository::class, function() {
            return new PotentialRankRepository();
        });

        // Bind Calculator
        $this->container->singleton(PotentialRankCalculator::class, function($container) {
            return new PotentialRankCalculator($container->make(PotentialRankRepository::class));
        });

        // Bind Service
        $this->container->singleton(PotentialRankService::class, function($container) {
            return new PotentialRankService(
                $container->make(PotentialRankRepository::class),
                $container->make(PotentialRankCalculator::class),
                $container->make(EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(PotentialRankController::class, function($container) {
            return new PotentialRankController(
                $container->make(PotentialRankService::class),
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
        $router->get('/rank/potential', PotentialRankController::class . '@getPotentialRank');

        // 2. Register RankPredicted event listener cascade
        $dispatcher = $this->container->make(EventDispatcherInterface::class);
        $service = $this->container->make(PotentialRankService::class);

        $dispatcher->addListener('RankPredicted', function($event) use ($service) {
            $studentId = $event->getStudentId();
            if ($studentId > 0) {
                try {
                    $service->recalculatePotentialRank($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Potential Rank Engine Hook Error: " . $e->getMessage());
                }
            }
        });
    }
}
