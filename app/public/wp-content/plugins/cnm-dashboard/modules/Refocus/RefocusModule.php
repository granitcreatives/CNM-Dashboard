<?php
namespace CNM\Dashboard\Modules\Refocus;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Modules\Refocus\Services\FocusSessionService;
use CNM\Dashboard\Modules\Refocus\Controllers\FocusSessionController;
use CNM\Dashboard\Routing\Router;

/**
 * Module bootstrap descriptor for focus sessions tracking (REFOCUS).
 */
class RefocusModule extends AbstractModule {
    /**
     * Get module unique machine name.
     *
     * @return string
     */
    public function getName(): string {
        return 'refocus';
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(FocusSessionRepository::class, function() {
            return new FocusSessionRepository();
        });

        // Bind Service
        $this->container->singleton(FocusSessionService::class, function($container) {
            return new FocusSessionService(
                $container->make(FocusSessionRepository::class),
                $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class)
            );
        });

        // Bind Controller
        $this->container->singleton(FocusSessionController::class, function($container) {
            return new FocusSessionController(
                $container->make(FocusSessionService::class),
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

        // Web view endpoints
        $router->web('/refocus', FocusSessionController::class . '@renderTimerPage', [
            \CNM\Dashboard\Routing\Middleware\LoginMiddleware::class,
            \CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class . ':refocus'
        ]);

        // REST API endpoints
        $router->post('/refocus/session', FocusSessionController::class . '@saveSession');
        $router->post('/refocus/session/start', FocusSessionController::class . '@startSession');
        $router->post('/refocus/session/pause', FocusSessionController::class . '@pauseSession');
        $router->post('/refocus/session/distraction', FocusSessionController::class . '@logDistraction');
        $router->post('/refocus/session/complete', FocusSessionController::class . '@completeSession');
        $router->post('/refocus/session/abandon', FocusSessionController::class . '@abandonSession');
        $router->post('/refocus/session/edit', FocusSessionController::class . '@editSession');
        $router->post('/refocus/session/delete', FocusSessionController::class . '@deleteSession');
        $router->get('/refocus/history', FocusSessionController::class . '@getHistory');
        $router->post('/refocus/session/sync', FocusSessionController::class . '@syncActiveSession');
        $router->get('/refocus/session/active', FocusSessionController::class . '@getActiveSession');
        $router->delete('/refocus/session/active', FocusSessionController::class . '@clearActiveSession');

        // Hook focus block completions to final persistence layer
        add_action('cnm_focus_block_completed', function(int $studentId, array $data) {
            $service = cnm_app(FocusSessionService::class);
            if ($service) {
                $service->persistSessionRecord($studentId, $data);
            }
        }, 10, 2);
    }
}
