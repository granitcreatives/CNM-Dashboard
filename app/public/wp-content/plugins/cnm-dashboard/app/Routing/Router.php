<?php
namespace CNM\Dashboard\Routing;

use WP_REST_Request;
use WP_REST_Response;

/**
 * Route Registrar & REST Wrapper
 * 
 * Maps clean routes to custom MVC controller actions inside WordPress.
 */
class Router {
    /**
     * Array of registered REST API routes.
     *
     * @var array
     */
    protected array $routes = [];

    /**
     * Array of registered Web page routes.
     *
     * @var array
     */
    protected array $webRoutes = [];

    /**
     * Target WordPress REST API namespace.
     *
     * @var string
     */
    protected string $namespace = 'cnm-dashboard/v1';

    /**
     * Register a GET REST route.
     *
     * @param string $uri
     * @param mixed  $action Controller action string or callable.
     * @return void
     */
    public function get(string $uri, $action): void {
        $this->addRoute('GET', $uri, $action);
    }

    /**
     * Register a POST REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @return void
     */
    public function post(string $uri, $action): void {
        $this->addRoute('POST', $uri, $action);
    }

    /**
     * Register a PUT REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @return void
     */
    public function put(string $uri, $action): void {
        $this->addRoute('PUT', $uri, $action);
    }

    /**
     * Register a DELETE REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @return void
     */
    public function delete(string $uri, $action): void {
        $this->addRoute('DELETE', $uri, $action);
    }

    /**
     * Register a Web page route with optional middleware array.
     *
     * @param string $uri
     * @param mixed  $action     Controller action string (e.g. ControllerClass@method) or callable.
     * @param array  $middleware Array of middleware class names.
     * @return void
     */
    public function web(string $uri, $action, array $middleware = []): void {
        $this->webRoutes[] = [
            'uri' => $uri,
            'action' => $action,
            'middleware' => $middleware
        ];
    }

    /**
     * Add route details to REST registry stack.
     *
     * @param string $method
     * @param string $uri
     * @param mixed  $action
     * @return void
     */
    protected function addRoute(string $method, string $uri, $action): void {
        $this->routes[] = [
            'method' => $method,
            'uri' => $uri,
            'action' => $action
        ];
    }

    /**
     * Wire routes hooks up to WordPress initialization events.
     *
     * @return void
     */
    public function registerRoutes(): void {
        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('template_redirect', [$this, 'handleWebRoutes']);
    }

    /**
     * Register each route in the WordPress REST engine.
     *
     * @return void
     */
    public function registerRestRoutes(): void {
        foreach ($this->routes as $route) {
            $uri = $route['uri'];
            // Convert REST parameters like /student/{id} to WordPress named regex groups /student/(?P<id>[a-zA-Z0-9_-]+)
            $wpUri = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $uri);

            register_rest_route($this->namespace, $wpUri, [
                'methods' => $route['method'],
                'callback' => $this->createCallback($route['action']),
                'permission_callback' => [$this, 'checkPermissions'],
            ]);
        }
    }

    /**
     * Match and handle web route requests on template_redirect hook.
     *
     * @return void
     */
    public function handleWebRoutes(): void {
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if ($path === false || empty($path)) {
            return;
        }

        // Support WordPress subdirectory installations by checking relative paths
        $homeUrlPath = parse_url(home_url(), PHP_URL_PATH) ?: '';
        $relativeSubpath = '/' . ltrim(substr($path, strlen($homeUrlPath)), '/');

        foreach ($this->webRoutes as $route) {
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $route['uri']);
            $pattern = '#^' . rtrim($pattern, '/') . '/?$#';

            if (preg_match($pattern, $relativeSubpath, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $this->executeWebAction($route['action'], $params, $route['middleware']);
                exit; // Terminate page execution after resolving the web route
            }
        }
    }

    /**
     * Execute middleware pipelines and dispatch web controllers.
     *
     * @param mixed $action
     * @param array $params
     * @param array $middleware
     * @return void
     */
    protected function executeWebAction($action, array $params = [], array $middleware = []): void {
        // 1. Run middleware pipeline
        foreach ($middleware as $middlewareEntry) {
            $parts = explode(':', $middlewareEntry);
            $middlewareClass = $parts[0];
            $args = isset($parts[1]) ? explode(',', $parts[1]) : [];

            if (class_exists($middlewareClass)) {
                $mwInstance = cnm_app($middlewareClass);
                if (method_exists($mwInstance, 'handle')) {
                    $result = $mwInstance->handle($params, $args);
                    if ($result === false) {
                        return; // Halt request processing (middleware handled redirect/response)
                    }
                }
            }
        }


        // 2. Dispatch action
        if (is_callable($action)) {
            $action($params);
            return;
        }

        if (is_string($action) && strpos($action, '@') !== false) {
            list($controllerClass, $method) = explode('@', $action);
            
            if (class_exists($controllerClass)) {
                $controller = cnm_app($controllerClass);
                if (method_exists($controller, $method)) {
                    $controller->$method($params);
                    return;
                }
            }
        }

        wp_die('Controller action not found.', 'Not Found', ['response' => 404]);
    }

    /**
     * Build REST callback wrapper executing controller methods dynamically.
     *
     * @param mixed $action
     * @return callable
     */
    protected function createCallback($action): callable {
        return function(WP_REST_Request $request) use ($action) {
            if (is_callable($action)) {
                return $action($request);
            }

            if (is_string($action) && strpos($action, '@') !== false) {
                list($controllerClass, $method) = explode('@', $action);
                
                if (class_exists($controllerClass)) {
                    $controller = cnm_app($controllerClass);
                    if (method_exists($controller, $method)) {
                        return $controller->$method($request);
                    }
                }
            }

            return new WP_REST_Response(['error' => 'Callback action not found'], 404);
        };
    }

    /**
     * Validate REST permissions checks.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    public function checkPermissions(WP_REST_Request $request): bool {
        if (!is_user_logged_in()) {
            return false;
        }

        $route = $request->get_route();

        // Add WordPress REST nonce validation (X-WP-Nonce) to /dashboard/braindump, /dashboard/focus, /dashboard/rewire
        if (
            strpos($route, '/dashboard/braindump') !== false ||
            strpos($route, '/dashboard/focus') !== false ||
            strpos($route, '/dashboard/rewire') !== false
        ) {
            $nonce = $request->get_header('X-WP-Nonce');
            if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
                return false;
            }
        }

        $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);

        // Verify product access permissions for REST API endpoints
        if (
            strpos($route, '/weakness') !== false ||
            strpos($route, '/tests') !== false ||
            strpos($route, '/dashboard/braindump') !== false ||
            strpos($route, '/dashboard/rise') !== false ||
            strpos($route, '/dashboard/panic-detector') !== false ||
            strpos($route, '/readiness') !== false ||
            strpos($route, '/rank') !== false ||
            strpos($route, '/missions') !== false
        ) {
            if (!$authz->hasProductAccess('rise')) {
                return false;
            }
        }

        if (strpos($route, '/dashboard/rewire') !== false) {
            if (!$authz->hasProductAccess('rewire')) {
                return false;
            }
        }

        if (
            strpos($route, '/refocus') !== false ||
            strpos($route, '/dashboard/focus') !== false
        ) {
            if (!$authz->hasProductAccess('refocus')) {
                return false;
            }
        }

        return true;
    }
}
