<?php
/**
 * RECONNECT Authoring Pipeline Routes
 * Isolated route registry for @cell-reconnect (Slice 1)
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\ContentEditorRoleMiddleware;
use CNM\Dashboard\App\Controllers\Reconnect\ReconnectAuthoringController;

// 1. Web Page Routes (strictly guarded by LoginMiddleware & ContentEditorRoleMiddleware)
if (isset($router)) {
    $router->web('/admin/reconnect-authoring', ReconnectAuthoringController::class . '@index', [
        LoginMiddleware::class,
        ContentEditorRoleMiddleware::class,
    ]);
    $router->web('/admin/reconnect-authoring/{id}', ReconnectAuthoringController::class . '@index', [
        LoginMiddleware::class,
        ContentEditorRoleMiddleware::class,
    ]);
    $router->web('/admin/reconnect-authoring/preview/{id}', ReconnectAuthoringController::class . '@preview', [
        LoginMiddleware::class,
        ContentEditorRoleMiddleware::class,
    ]);
}

// 2. Direct WordPress REST API Route Hook (cnm-dashboard/v1) — Single Authoritative Registration
add_action('rest_api_init', function () {
    $namespace = 'cnm-dashboard/v1';

    $ctrl = function () {
        return function_exists('cnm_app')
            ? cnm_app(ReconnectAuthoringController::class)
            : new ReconnectAuthoringController(
                cnm_app(\CNM\Dashboard\Services\Reconnect\ReconnectAuthoringService::class),
                cnm_app(\CNM\Dashboard\Database\CourseRepository::class),
                cnm_app(\CNM\Dashboard\Database\CheckpointRepository::class),
                cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
    };

    $routes = [
        ['/admin/reconnect-authoring/lessons', 'GET', 'listLessons'],
        ['/admin/reconnect-authoring/lessons', 'POST', 'createLesson'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)', 'GET', 'getLesson'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)', 'POST', 'updateLesson'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/media', 'POST', 'saveMedia'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/captions', 'POST', 'saveCaptions'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/visuals', 'POST', 'saveVisual'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/visuals/(?P<visual_id>[a-zA-Z0-9_\-]+)', 'DELETE', 'deleteVisual'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/formula-cards', 'POST', 'saveFormulaCards'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/handbook', 'POST', 'saveHandbook'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/pee-spec', 'POST', 'savePeeSpec'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/checkpoint', 'POST', 'saveCheckpoint'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/validate', 'POST', 'validateLesson'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/publish', 'POST', 'publishLesson'],
        ['/admin/reconnect-authoring/lessons/(?P<id>\d+)/unpublish', 'POST', 'unpublishLesson'],
        ['/admin/reconnect-authoring/taxonomy', 'GET', 'getTaxonomy'],
        ['/admin/reconnect-authoring/practice-candidates', 'GET', 'getPracticeCandidates'],
        ['/admin/reconnect-authoring/preview-data/(?P<id>\d+)', 'GET', 'getPreviewData'],
    ];

    foreach ($routes as [$routePath, $method, $handler]) {
        register_rest_route($namespace, $routePath, [
            'methods'             => $method,
            'callback'            => function (WP_REST_Request $request) use ($ctrl, $handler) {
                return $ctrl()->$handler($request);
            },
            'permission_callback' => function (WP_REST_Request $request) use ($ctrl) {
                return $ctrl()->checkRestPermission($request);
            },
        ]);
    }
});
