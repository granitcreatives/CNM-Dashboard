<?php
namespace CNM\Dashboard\Modules\MissionEngine;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\MissionEngine\Database\MissionRepository;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionGenerator;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionAggregator;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionService;
use CNM\Dashboard\Modules\MissionEngine\Controllers\MissionController;
use CNM\Dashboard\Routing\Router;

/**
 * Module bootstrap descriptor for daily checklists.
 */
class MissionEngineModule extends AbstractModule {
    /**
     * Get unique name.
     *
     * @return string
     */
    public function getName(): string {
        return 'mission-engine';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(MissionRepository::class, function() {
            return new MissionRepository();
        });

        // Bind Generator
        $this->container->singleton(MissionGenerator::class, function($container) {
            return new MissionGenerator(
                $container->make(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)
            );
        });

        // Bind Aggregator
        $this->container->singleton(MissionAggregator::class, function() {
            return new MissionAggregator();
        });

        // Bind Service
        $this->container->singleton(MissionService::class, function($container) {
            return new MissionService(
                $container->make(MissionRepository::class),
                $container->make(MissionGenerator::class),
                $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(MissionController::class, function($container) {
            return new MissionController(
                $container->make(MissionService::class),
                $container->make(MissionAggregator::class),
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
        });
    }

    /**
     * Boot routes.
     *
     * @return void
     */
    public function boot(): void {
        $router = $this->container->make(Router::class);

        // 1. Web Page Routes
        $router->web('/missions', MissionController::class . '@renderOverviewPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise'
        ]);
        $router->web('/missions/{id}', MissionController::class . '@renderDetailPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise'
        ]);

        // REST APIs
        $router->get('/missions', MissionController::class . '@getMissions');
        $router->post('/missions/generate-bonus', MissionController::class . '@generateBonusSet');
        $router->post('/missions/{slot}/start', MissionController::class . '@startMission');
        $router->post('/missions/{slot}/complete', MissionController::class . '@completeMission');
    }
}
