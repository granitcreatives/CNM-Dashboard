<?php
/**
 * Web Page Routes Configuration
 */

use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\StudentRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\ParentRoleMiddleware;

// Enforce login and student role checks for student dashboard portal
$router->web('/dashboard', 'CNM\\Dashboard\\Modules\\Dashboard\\Controllers\\DashboardController@index', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);

// Enforce login and parent role checks for parent dashboard portal
$router->web('/parent', 'CNM\\Dashboard\\App\\Controllers\\DashboardController@parentIndex', [
    LoginMiddleware::class,
    ParentRoleMiddleware::class
]);
