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
            // Constrain {id} and {*_id} parameters to digits (\d+) so literal endpoints like /catalogue and /all are never shadowed
            $wpUri = preg_replace('/\{(id|[a-zA-Z0-9_]*_id)\}/', '(?P<$1>\d+)', $uri);
            $wpUri = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $wpUri);

            register_rest_route($this->namespace, $wpUri, [
                'methods' => $route['method'],
                'callback' => $this->createCallback($route['action']),
                'permission_callback' => [$this, 'checkPermissions'],
            ]);

            // Also register under cnm-dashboard/v2 for frontend widgets calling v2/journey
            if (str_starts_with($uri, '/journey')) {
                register_rest_route('cnm-dashboard/v2', $wpUri, [
                    'methods' => $route['method'],
                    'callback' => $this->createCallback($route['action']),
                    'permission_callback' => [$this, 'checkPermissions'],
                ]);
            }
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
            // Support optional inline parameter regex constraints (e.g. {id:\d+})
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+):([^}]+)\}/', '(?P<$1>$2)', $route['uri']);
            // Constrain {id} parameters to digits (\d+) so literal sub-routes like /tests/history and /tests/add are never shadowed
            $pattern = preg_replace('/\{id\}/', '(?P<id>\d+)', $pattern);
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[a-zA-Z0-9_-]+)', $pattern);
            $pattern = '#^' . rtrim($pattern, '/') . '/?$#';

            if (preg_match($pattern, $relativeSubpath, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                status_header(200);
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
     * @return bool|\WP_Error
     */
    public function checkPermissions(WP_REST_Request $request): bool|\WP_Error {
        // Fail closed immediately for any logged-in user whose account has been disabled
        $currentUserId = (int) get_current_user_id();
        if ($currentUserId > 0 && get_user_meta($currentUserId, 'cnm_account_disabled', true)) {
            return new \WP_Error(
                'cnm_account_disabled',
                'Your account has been disabled. Please contact the administrator.',
                ['status' => 403]
            );
        }

        // Targeted media streaming route exception:
        // Applies EXCLUSIVELY to the exact pattern: /{namespace}/courses/lessons/{id}/media
        // Without weakening any other REST routes across the plugin or platform.
        $mediaPattern = '#^/' . preg_quote(trim($this->namespace, '/'), '#') . '/courses/lessons/\d+/media$#';
        if (preg_match($mediaPattern, $request->get_route())) {
            $token = (string) $request->get_param('session_token');
            $studentId = (int) $request->get_param('student_id');
            $lessonId = (int) $request->get_param('id');

            // Require presence of signed session token parameters
            if (empty($token) || $studentId <= 0 || $lessonId <= 0) {
                return false;
            }

            if (get_user_meta($studentId, 'cnm_account_disabled', true)) {
                return new \WP_Error(
                    'cnm_account_disabled',
                    'Your account has been disabled. Please contact the administrator.',
                    ['status' => 403]
                );
            }

            // If a different logged-in student attempts to access this token, fail closed immediately
            if ($currentUserId > 0 && $currentUserId !== $studentId && !user_can($currentUserId, 'manage_options')) {
                $auth = class_exists(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
                    ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
                    : null;
                if (!$auth || !$auth->isParentOf($currentUserId, $studentId)) {
                    return false;
                }
            }

            return true;
        }

        $ns = preg_quote(trim($this->namespace, '/'), '#');

        // Asynchronous Gateway Webhook: Authenticated via cryptographic HMAC signature header
        if (preg_match('#^/' . $ns . '/commerce/webhook$#', $request->get_route())) {
            return true;
        }

        // Public Commercial Offer Catalog
        if (preg_match('#^/' . $ns . '/commerce/offers$#', $request->get_route())) {
            return true;
        }

        // Commercial Checkout & Verification (Supports guest checkout or logged-in student)
        if (preg_match('#^/' . $ns . '/commerce/orders$#', $request->get_route()) ||
            preg_match('#^/' . $ns . '/commerce/orders/\d+/verify-browser-callback$#', $request->get_route())) {
            return true;
        }

        // Public Mobile OTP Sign-In Endpoints (Controller enforces CSRF nonce + Sec-Fetch-Site + AuthRateLimiter)
        if (preg_match('#^/' . $ns . '/auth/otp/(?:send|verify)$#', $request->get_route())) {
            return true;
        }

        // Operational Readiness & Admin Preflight Endpoints: Require manage_options
        if (preg_match('#^/' . $ns . '/ops/#', $request->get_route())) {
            return current_user_can('manage_options');
        }

        // Commerce Admin Endpoints: Require manage_options
        if (preg_match('#^/' . $ns . '/commerce/admin/#', $request->get_route())) {
            return current_user_can('manage_options');
        }

        // Course Admin Authoring Provisioning, Quick-Content, Bulk Importer, Pilot Readiness & Media Presign Endpoints: Require manage_options
        if (preg_match('#^/' . $ns . '/courses/admin/(?:provision-canonical-chapters|sections/\d+/quick-content|bulk-import/(?:preview|commit|template|seed-starter-pyq-pack)|media/presigned-upload|pilot-readiness|provision-pilot-study-packs)$#', $request->get_route())) {
            return current_user_can('manage_options');
        }

        // All other REST routes require active WordPress user authentication
        $userId = (int) get_current_user_id();
        if (!$userId || !is_user_logged_in()) {
            return false;
        }

        if (get_user_meta($userId, 'cnm_account_disabled', true)) {
            return new \WP_Error(
                'cnm_account_disabled',
                'Your account has been disabled. Please contact the administrator.',
                ['status' => 403]
            );
        }

        return true;
    }
}
