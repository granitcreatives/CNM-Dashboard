<?php
namespace CNM\Dashboard\Modules\ReadinessEngine;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository;
use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessCalculator;
use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessAggregator;
use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService;
use CNM\Dashboard\Modules\ReadinessEngine\Controllers\ReadinessController;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Contracts\EventDispatcherInterface;

/**
 * Module bootstrap descriptor for cognitive and academic readiness score aggregation.
 */
class ReadinessEngineModule extends AbstractModule {
    /**
     * Get unique name.
     *
     * @return string
     */
    public function getName(): string {
        return 'readiness-engine';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(ReadinessRepository::class, function() {
            return new ReadinessRepository();
        });

        // Bind Calculator
        $this->container->singleton(ReadinessCalculator::class, function($container) {
            return new ReadinessCalculator($container->make(ReadinessRepository::class));
        });

        // Bind Aggregator
        $this->container->singleton(ReadinessAggregator::class, function($container) {
            return new ReadinessAggregator($container->make(ReadinessRepository::class));
        });

        // Bind Service
        $this->container->singleton(ReadinessService::class, function($container) {
            return new ReadinessService(
                $container->make(ReadinessRepository::class),
                $container->make(ReadinessCalculator::class),
                $container->make(EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(ReadinessController::class, function($container) {
            return new ReadinessController(
                $container->make(ReadinessService::class),
                $container->make(ReadinessAggregator::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
        });
    }

    /**
     * Boot routes and register asynchronous event recalculation hooks.
     *
     * @return void
     */
    public function boot(): void {
        // 1. Register REST API route
        $router = $this->container->make(Router::class);
        $router->get('/readiness', ReadinessController::class . '@getReadiness');

        // 2. Register Recalculation Listeners
        $dispatcher = $this->container->make(EventDispatcherInterface::class);
        $service = $this->container->make(ReadinessService::class);

        $recalcHandler = function($event) use ($service) {
            $studentId = $event->getStudentId();
            if ($studentId > 0) {
                try {
                    $service->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Readiness Engine Event Hook Error: " . $e->getMessage());
                }
            }
        };

        $dispatcher->addListener('TestAttemptSubmitted', $recalcHandler);
        $dispatcher->addListener('MissionCompleted', $recalcHandler);
        $dispatcher->addListener('WeaknessDetected', $recalcHandler);
        $dispatcher->addListener('WeaknessUpdated', $recalcHandler);
        $dispatcher->addListener('WeaknessResolved', $recalcHandler);
        $dispatcher->addListener('FocusSessionCompleted', $recalcHandler);
    }
}
