<?php
namespace CNM\Dashboard\Modules\TestManagement;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;
use CNM\Dashboard\Modules\TestManagement\Services\TestService;
use CNM\Dashboard\Modules\TestManagement\Controllers\TestController;
use CNM\Dashboard\Routing\Router;

/**
 * Module bootstrap descriptor for academic test management.
 */
class TestManagementModule extends AbstractModule {
    /**
     * Get module unique machine name.
     *
     * @return string
     */
    public function getName(): string {
        return 'test-management';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(TestRepository::class, function() {
            return new TestRepository();
        });

        // Bind Service
        $this->container->singleton(TestService::class, function($container) {
            return new TestService(
                $container->make(TestRepository::class),
                $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(TestController::class, function($container) {
            return new TestController(
                $container->make(TestService::class),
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

        // 1. Register Web page view endpoints (underlying student test evidence shared by RISE Readiness & REFOCUS Mock Autopsy;
        //    TestController::checkAccess() enforces readiness_meter || mock_autopsy tool access, parent read-only rules, and strict student ownership)
        $router->web('/tests/add', TestController::class . '@renderAddTestPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise,refocus'
        ]);
        $router->web('/tests/history', TestController::class . '@renderHistoryPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise,refocus'
        ]);
        $router->web('/tests/{id}', TestController::class . '@renderDetailsPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':rise,refocus'
        ]);

        // 2. Register REST API endpoints
        $router->post('/tests', TestController::class . '@submitAttempt');
        $router->post('/tests/manual', TestController::class . '@submitManualAttempt');
        $router->get('/tests/history', TestController::class . '@getHistory');
        $router->get('/tests/summary', TestController::class . '@getSummary');
        $router->get('/tests/{id}', TestController::class . '@getAttemptDetailRest');
        $router->post('/tests/create', TestController::class . '@createTest');
    }
}
