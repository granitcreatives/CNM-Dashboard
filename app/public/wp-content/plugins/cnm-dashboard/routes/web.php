<?php
/**
 * Web Page Routes Configuration
 */

use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\GuestMiddleware;
use CNM\Dashboard\Routing\Middleware\StudentRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\ParentRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\OnboardingMiddleware;
use CNM\Dashboard\Routing\Middleware\AdminRoleMiddleware;

// 1. Guest Auth Pages (Redirect to dashboard/parent if already logged in)
$router->web('/login', 'CNM\\Dashboard\\App\\Controllers\\AuthController@login', [GuestMiddleware::class]);
$router->web('/register', 'CNM\\Dashboard\\App\\Controllers\\AuthController@register', [GuestMiddleware::class]);
$router->web('/forgot-password', 'CNM\\Dashboard\\App\\Controllers\\AuthController@forgotPassword', [GuestMiddleware::class]);
$router->web('/logout', 'CNM\\Dashboard\\App\\Controllers\\AuthController@logout');

// 2. Student Onboarding Check (Requires login, restricted to non-onboarded students)
$router->web('/onboarding', 'CNM\\Dashboard\\App\\Controllers\\OnboardingController@show', [
    LoginMiddleware::class,
    OnboardingMiddleware::class
]);

// 3. Enforce login and student role checks for student dashboard portal
$router->web('/dashboard', 'CNM\\Dashboard\\Modules\\Dashboard\\Controllers\\DashboardController@index', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/journey', 'CNM\\Dashboard\\Modules\\Dashboard\\Controllers\\DashboardController@index', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);

// 4. Enforce login and parent role checks for parent dashboard portal
$router->web('/parent', 'CNM\\Dashboard\\App\\Controllers\\DashboardController@parentIndex', [
    LoginMiddleware::class,
    ParentRoleMiddleware::class
]);

// 5. Admin Access switch board and search (Requires admin roles)
$router->web('/admin', 'CNM\\Dashboard\\App\\Controllers\\AdminController@index', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);
$router->web('/admin/switch', 'CNM\\Dashboard\\App\\Controllers\\AdminController@switchStudent', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);
$router->web('/admin/create-student', 'CNM\\Dashboard\\App\\Controllers\\AdminController@createStudent', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);
$router->web('/admin/permissions', 'CNM\\Dashboard\\App\\Controllers\\AdminController@updatePermissions', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);
$router->web('/admin/beta', 'CNM\\Dashboard\\App\\Controllers\\BetaAdminController@index', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);

// 6. Universal Tool API endpoints (RISE, REWIRE, REFOCUS tools)
$router->get('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@loadState');
$router->post('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveState');
$router->delete('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@softDeleteState');
$router->post('/tools/recover', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@recoverState');
$router->get('/tools/history', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getToolHistory');


