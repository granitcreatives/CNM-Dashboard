<?php
namespace CNM\Dashboard\Modules\WeaknessRadar;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\WeaknessRadar\Database\WeaknessRepository;
use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessAnalyzer;
use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessAggregator;
use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService;
use CNM\Dashboard\Modules\WeaknessRadar\Controllers\WeaknessController;
use CNM\Dashboard\Routing\Router;

/**
 * Module bootstrap descriptor for academic weakness radar diagnostics.
 */
class WeaknessRadarModule extends AbstractModule {
    /**
     * Get unique name.
     *
     * @return string
     */
    public function getName(): string {
        return 'weakness-radar';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(WeaknessRepository::class, function() {
            return new WeaknessRepository();
        });

        // Bind Analyzer
        $this->container->singleton(WeaknessAnalyzer::class, function() {
            return new WeaknessAnalyzer();
        });

        // Bind Aggregator
        $this->container->singleton(WeaknessAggregator::class, function($container) {
            return new WeaknessAggregator($container->make(WeaknessRepository::class));
        });

        // Bind Service
        $this->container->singleton(WeaknessService::class, function($container) {
            return new WeaknessService(
                $container->make(WeaknessRepository::class),
                $container->make(WeaknessAnalyzer::class),
                $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class)
            );
        });

        // Bind the Test Management QuestionAnalysisInterface bridge to WeaknessService
        $this->container->singleton(
            \CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class,
            function($container) {
                return $container->make(WeaknessService::class);
            }
        );

        // Bind Controller
        $this->container->singleton(WeaknessController::class, function($container) {
            return new WeaknessController(
                $container->make(WeaknessService::class),
                $container->make(WeaknessAggregator::class),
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
        $router->web('/weaknesses', WeaknessController::class . '@renderOverviewPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise'
        ]);
        $router->web('/weaknesses/{id}', WeaknessController::class . '@renderDetailPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise'
        ]);

        // 2. REST API Endpoints
        $router->get('/weakness', WeaknessController::class . '@getWeaknesses');
        $router->get('/weakness/summary', WeaknessController::class . '@getSummary');
    }
}
