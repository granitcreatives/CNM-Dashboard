<?php
declare(strict_types=1);

/**
 * NTA CBT Exam Engine Routes (Track B — Schema 8.29.0)
 * Included by RouteServiceProvider where `$router` is already in scope.
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\App\Controllers\Rise\CbtExamController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;

if (isset($router)) {
    // Web Views
    $router->web('/dashboard/rise/cbt', CbtExamController::class . '@showCbtHubWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rise/cbt/attempt/{uid}', CbtExamController::class . '@showCbtCockpitWeb', [
        LoginMiddleware::class,
    ]);

    // REST API Endpoints under /wp-json/cnm-dashboard/v1/rise/cbt/*
    $router->get('/rise/cbt/tests', CbtExamController::class . '@listTests');
    $router->post('/rise/cbt/attempts/start', CbtExamController::class . '@startAttempt');
    $router->get('/rise/cbt/attempts/{uid}', CbtExamController::class . '@getAttempt');
    $router->post('/rise/cbt/attempts/{uid}/response', CbtExamController::class . '@saveResponse');
    $router->post('/rise/cbt/attempts/{uid}/submit', CbtExamController::class . '@submitAttempt');
    $router->get('/rise/cbt/history', CbtExamController::class . '@getHistory');
}
