<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\App\ServiceProvider;
use CNM\Dashboard\App\Application;
use CNM\Dashboard\Routing\Router;

/**
 * Route Service Provider
 * 
 * Boots and registers routes for the application.
 */
class RouteServiceProvider extends ServiceProvider {
    /**
     * Register bindings in the container.
     *
     * @return void
     */
    public function register(): void {
        // Router singleton is already bound in Application bootstrap.
    }

    /**
     * Boot the route definitions.
     *
     * @return void
     */
    public function boot(): void {
        $router = $this->container->make(Router::class);
        $app = $this->container->make(Application::class);

        $routeFiles = [
            'web.php',
            'legal-commerce.php',
            'cbt-engine.php',
            'media-parent-ops.php',
            'ops-health.php',
            'admin-governance.php',
            'auth-pwa.php',
            'starter-pyq.php',
            'admin-core.php',
            'student-learning.php',
            'admin-ops.php',
        ];

        foreach ($routeFiles as $routeFile) {
            $path = $app->basePath('routes' . DIRECTORY_SEPARATOR . $routeFile);
            if (file_exists($path)) {
                // Expose $router variable for route mapping declarations
                include $path;
            }
        }
    }
}
