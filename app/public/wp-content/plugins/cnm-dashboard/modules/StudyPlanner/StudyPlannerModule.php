<?php
namespace CNM\Dashboard\Modules\StudyPlanner;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\StudyPlanner\Database\StudyPlannerRepository;
use CNM\Dashboard\Modules\StudyPlanner\Services\StudyPlannerService;
use CNM\Dashboard\Modules\StudyPlanner\Controllers\StudyPlannerController;
use CNM\Dashboard\Routing\Router;

/**
 * Module bootstrap descriptor for Study Planner.
 */
class StudyPlannerModule extends AbstractModule {
    /**
     * Get module unique machine name.
     *
     * @return string
     */
    public function getName(): string {
        return 'study-planner';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(StudyPlannerRepository::class, function() {
            return new StudyPlannerRepository();
        });

        // Bind Service
        $this->container->singleton(StudyPlannerService::class, function($container) {
            return new StudyPlannerService(
                $container->make(StudyPlannerRepository::class),
                $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class),
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(StudyPlannerController::class, function($container) {
            return new StudyPlannerController(
                $container->make(StudyPlannerService::class),
                $container->make(StudyPlannerRepository::class),
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
        });
    }

    /**
     * Boot routes and hooks.
     *
     * @return void
     */
    public function boot(): void {
        $router = $this->container->make(Router::class);

        // REST API routes for Study Planner
        $router->get('/planner/tasks', StudyPlannerController::class . '@getTasks');
        $router->post('/planner/tasks', StudyPlannerController::class . '@createTask');
        $router->put('/planner/tasks', StudyPlannerController::class . '@updateTask');
        $router->delete('/planner/tasks', StudyPlannerController::class . '@deleteTask');
        $router->post('/planner/focus', StudyPlannerController::class . '@logFocus');
        $router->get('/planner/metrics', StudyPlannerController::class . '@getMetrics');
    }
}
