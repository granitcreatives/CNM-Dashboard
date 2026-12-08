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
     * Active route-group stack for scoped group permissions and prefixes.
     *
     * @var array<int, array{prefix: string, permission: mixed}>
     */
    protected array $groupStack = [];

    /**
     * Register a group of REST/Web routes sharing prefix and/or permission callback.
     *
     * @param array    $attributes ['prefix' => string, 'permission' => callable|string|array]
     * @param callable $callback   Receives $this Router instance.
     * @return void
     */
    public function group(array $attributes, callable $callback): void {
        $this->groupStack[] = [
            'prefix'     => isset($attributes['prefix']) ? '/' . trim((string) $attributes['prefix'], '/') : '',
            'permission' => $attributes['permission'] ?? null,
        ];
        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Register a GET REST route.
     *
     * @param string $uri
     * @param mixed  $action     Controller action string or callable.
     * @param mixed  $permission Optional route-level permission policy/callback.
     * @return void
     */
    public function get(string $uri, $action, $permission = null): void {
        $this->addRoute('GET', $uri, $action, $permission);
    }

    /**
     * Register a POST REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @param mixed  $permission Optional route-level permission policy/callback.
     * @return void
     */
    public function post(string $uri, $action, $permission = null): void {
        $this->addRoute('POST', $uri, $action, $permission);
    }

    /**
     * Register a PUT REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @param mixed  $permission Optional route-level permission policy/callback.
     * @return void
     */
    public function put(string $uri, $action, $permission = null): void {
        $this->addRoute('PUT', $uri, $action, $permission);
    }

    /**
     * Register a DELETE REST route.
     *
     * @param string $uri
     * @param mixed  $action
     * @param mixed  $permission Optional route-level permission policy/callback.
     * @return void
     */
    public function delete(string $uri, $action, $permission = null): void {
        $this->addRoute('DELETE', $uri, $action, $permission);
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
     * @param mixed  $permission
     * @return void
     */
    protected function addRoute(string $method, string $uri, $action, $permission = null): void {
        $prefix = '';
        $groupPermission = null;
        foreach ($this->groupStack as $grp) {
            if ($grp['prefix'] !== '' && $grp['prefix'] !== '/') {
                $prefix .= $grp['prefix'];
            }
            if ($grp['permission'] !== null) {
                $groupPermission = $grp['permission'];
            }
        }
        $fullUri = $prefix !== '' ? ($prefix . '/' . ltrim($uri, '/')) : $uri;

        $this->routes[] = [
            'method'     => $method,
            'uri'        => $fullUri,
            'action'     => $action,
            'permission' => $permission ?? $groupPermission,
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

            $permissionCallback = function (WP_REST_Request $request) use ($route) {
                return $this->checkPermissionsForRoute($request, $route);
            };

            register_rest_route($this->namespace, $wpUri, [
                'methods' => $route['method'],
                'callback' => $this->createCallback($route['action']),
                'permission_callback' => $permissionCallback,
            ]);

            // Also register under cnm-dashboard/v2 for frontend widgets calling v2/journey
            if (str_starts_with($uri, '/journey')) {
                register_rest_route('cnm-dashboard/v2', $wpUri, [
                    'methods' => $route['method'],
                    'callback' => $this->createCallback($route['action']),
                    'permission_callback' => $permissionCallback,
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
     * Validate REST permissions checks using route-group policies.
     *
     * @param WP_REST_Request $request
     * @return bool|\WP_Error
     */
    public function checkPermissions(WP_REST_Request $request): bool|\WP_Error {
        return $this->checkPermissionsForRoute($request, null);
    }

    /**
     * Validate REST permissions for a specific route or matched route group.
     * Never relies solely on `is_user_logged_in()`.
     *
     * @param WP_REST_Request $request
     * @param array|null      $route
     * @return bool|\WP_Error
     */
    public function checkPermissionsForRoute(WP_REST_Request $request, ?array $route = null): bool|\WP_Error {
        // Fail closed immediately for any logged-in user whose account has been disabled
        $currentUserId = (int) get_current_user_id();
        if ($currentUserId > 0 && get_user_meta($currentUserId, 'cnm_account_disabled', true)) {
            return new \WP_Error(
                'cnm_account_disabled',
                'Your account has been disabled. Please contact the administrator.',
                ['status' => 403]
            );
        }

        $reqRoute = (string) $request->get_route();
        $method   = strtoupper((string) $request->get_method());
        $ns       = preg_quote(trim($this->namespace, '/'), '#');
        $nsV2     = preg_quote('cnm-dashboard/v2', '#');
        $nsRegex  = '(?:' . $ns . '|' . $nsV2 . ')';

        // 1. Targeted media streaming route exception:
        // Applies EXCLUSIVELY to the exact pattern: /{namespace}/courses/lessons/{id}/media
        $mediaPattern = '#^/' . $ns . '/courses/lessons/\d+/media$#';
        if (preg_match($mediaPattern, $reqRoute)) {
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
                if (!\CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($currentUserId, $studentId)) {
                    return false;
                }
            }

            return true;
        }

        // 2. Explicit route/group permission callback if defined on the route
        if (is_array($route) && isset($route['permission']) && $route['permission'] !== null) {
            $perm = $route['permission'];
            if (is_callable($perm)) {
                return $perm($request);
            }
            if (is_string($perm)) {
                return $this->evaluateRouteGroup($perm, $request, $currentUserId);
            }
        }

        // 3. Authoritative route-group classification (no route falls back solely to is_user_logged_in)
        $group = $this->resolveRouteGroup($reqRoute, $method, $nsRegex);
        return $this->evaluateRouteGroup($group, $request, $currentUserId);
    }

    /**
     * Map every REST URI + method to an explicit authorization group.
     */
    protected function resolveRouteGroup(string $reqRoute, string $method, string $nsRegex): string {
        // Public endpoints (cryptographically signed, catalog, guest checkout, rate-limited OTP)
        if (preg_match('#^/' . $nsRegex . '/commerce/webhook$#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/commerce/offers$#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/commerce/orders$#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/commerce/orders/\d+/verify-browser-callback$#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/auth/otp/(?:send|verify)$#', $reqRoute)
        ) {
            return 'public';
        }

        // Doubt staff endpoints (admin OR tutor/doubt-desk staff)
        if (preg_match('#^/' . $nsRegex . '/courses/admin/doubts/#', $reqRoute)) {
            return 'staff_doubts';
        }

        // CRM staff endpoints (admin OR CRM staff OR Counsellor)
        if (preg_match('#^/' . $nsRegex . '/courses/admin/identities(?:/|$)#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/courses/admin/staff-tasks(?:/|$)#', $reqRoute)
        ) {
            return 'staff_crm';
        }

        // Mentor workspace endpoints (admin OR eligible mentor/tutor)
        if (preg_match('#^/' . $nsRegex . '/mentoring/mentor/#', $reqRoute)) {
            return 'mentor_workspace';
        }

        // Granular Staff Ops Route Groups
        if (preg_match('#^/' . $nsRegex . '/commerce/admin/#', $reqRoute)) {
            return 'staff_commerce';
        }
        if (preg_match('#^/' . $nsRegex . '/live-sessions/admin(?:/|$)#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/(?:batches/admin|admin/batches)(?:/|$)#', $reqRoute)
        ) {
            return 'staff_batches';
        }
        if (preg_match('#^/' . $nsRegex . '/(?:comms/admin|admin/comms)(?:/|$)#', $reqRoute)) {
            return 'staff_comms';
        }
        if (preg_match('#^/' . $nsRegex . '/(?:reports/admin|admin/reports)(?:/|$)#', $reqRoute)) {
            return 'staff_reports';
        }
        if (preg_match('#^/' . $nsRegex . '/ops/audit(?:/|$)#', $reqRoute)) {
            return 'staff_audit';
        }
        if (preg_match('#^/' . $nsRegex . '/ops/queues(?:/|$)#', $reqRoute)) {
            return 'staff_queues';
        }
        if (preg_match('#^/' . $nsRegex . '/courses/admin/#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/admin/reconnect-authoring(?:/|$)#', $reqRoute)
            || ($method !== 'GET' && preg_match('#^/' . $nsRegex . '/courses(?:/\d+(?:/sections|/lessons)?|/sections/\d+|/lessons/\d+(?:/(?:resource|media-upload|captions|visuals(?:/[a-zA-Z0-9_-]+)?|formula-chart|handbook|outline|checkpoint|publish|unpublish))?|/checkpoints/\d+/(?:publish|unpublish))?$#', $reqRoute))
            || ($method === 'GET' && preg_match('#^/' . $nsRegex . '/courses/lessons/\d+/checkpoint$#', $reqRoute))
        ) {
            return 'staff_curriculum';
        }

        // Admin-only endpoints (manage_options)
        if (preg_match('#^/' . $nsRegex . '/ops/#', $reqRoute)
            || preg_match('#^/' . $nsRegex . '/admin/#', $reqRoute)
        ) {
            return 'admin_only';
        }

        // Parent linking endpoint (parent role or admin)
        if (preg_match('#^/' . $nsRegex . '/parent/link-child$#', $reqRoute)) {
            return 'parent_only';
        }

        // Private student-only mindset/reflection routes (parents explicitly barred)
        if (preg_match('#^/' . $nsRegex . '/rewire/#', $reqRoute)) {
            return 'student_private';
        }

        // Language preference route (allows cross-student/parent session-only observer testing)
        if (preg_match('#^/' . $nsRegex . '/student/preferences/lang$#', $reqRoute)) {
            return 'authenticated_cnm_role';
        }

        // Self-service privacy, notifications, and onboarding checklist
        if (preg_match('#^/' . $nsRegex . '/(?:privacy|notifications|onboarding/checklist)(?:/|$)#', $reqRoute)) {
            return 'authenticated_cnm_role';
        }

        // Standard student workspace (student self-access, verified parent read-only, or admin)
        if (preg_match('#^/' . $nsRegex . '/(?:today|plan|tools|dashboard|operator|progress|blueprint|review-queue|mock-autopsy|refocus|reinforce|rise|arena|practice|courses|journey|live-sessions|mentoring|student)(?:/|$)#', $reqRoute)) {
            return 'student_workspace';
        }

        return 'authenticated_cnm_role';
    }

    /**
     * Evaluate permissions for a resolved route group.
     */
    protected function evaluateRouteGroup(string $group, WP_REST_Request $request, int $currentUserId): bool|\WP_Error {
        if ($group === 'public') {
            return true;
        }

        if ($currentUserId <= 0 || !is_user_logged_in()) {
            return false;
        }

        $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = \CNM\Dashboard\Services\Auth\AuthorizationService::isAdminUser($user);

        if ($group === 'admin_only') {
            return $isAdmin;
        }

        if ($group === 'staff_doubts') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageDoubts($user);
        }

        if ($group === 'staff_crm') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageCrm($user);
        }

        if ($group === 'staff_curriculum') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageCurriculum($user);
        }

        if ($group === 'staff_commerce') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageCommerce($user);
        }

        if ($group === 'staff_batches') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageBatches($user);
        }

        if ($group === 'staff_comms') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageComms($user);
        }

        if ($group === 'staff_reports') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageReports($user);
        }

        if ($group === 'staff_audit') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canViewAuditLog($user);
        }

        if ($group === 'staff_queues') {
            return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageQueues($user);
        }

        if ($group === 'mentor_workspace') {
            return $isAdmin || \CNM\Dashboard\Services\Auth\AuthorizationService::isMentorUser($user);
        }

        if ($group === 'parent_only') {
            return $isAdmin || \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);
        }

        $isParent  = \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);
        $isStudent = \CNM\Dashboard\Services\Auth\AuthorizationService::isStudentUser($user)
            || in_array('subscriber', $roles, true);
        $isMentor  = \CNM\Dashboard\Services\Auth\AuthorizationService::isMentorUser($user);
        $isStaff   = \CNM\Dashboard\Services\Auth\AuthorizationService::isAnyStaffUser($user);

        if (!$isAdmin && !$isParent && !$isStudent && !$isMentor && !$isStaff) {
            return false;
        }

        if ($group === 'student_private') {
            if ($isAdmin) {
                return true;
            }
            if ($isParent && !$isStudent) {
                return false;
            }
            $requestedId = (int) ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0);
            if ($requestedId > 0 && $requestedId !== $currentUserId) {
                return false;
            }
            return $isStudent;
        }

        if ($group === 'student_workspace') {
            if ($isAdmin) {
                return true;
            }
            $requestedId = (int) ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0);
            if ($requestedId > 0 && $requestedId !== $currentUserId) {
                if ($isParent) {
                    return \CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($currentUserId, $requestedId);
                }
                if ($isMentor || $isStaff) {
                    return (int) get_user_meta($requestedId, 'cnm_assigned_mentor_id', true) === $currentUserId
                        || $isStaff;
                }
                // Cross-student access is strictly forbidden for students
                return false;
            }
            return true;
        }

        // 'authenticated_cnm_role': requires verified CNM role/capability (already checked above)
        return true;
    }
}
