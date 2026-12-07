<?php
declare(strict_types=1);

/**
 * Operational Health Probes & Production Preflight Routes
 *
 * Included by RouteServiceProvider (`$router` is already in scope).
 *
 * Routes:
 * - GET /healthz         (public lightweight liveness probe, HTTP 200 JSON)
 * - GET /readyz          (public readiness probe checking DB + schema parity, HTTP 200/503 JSON)
 * - GET /ops/preflight   (REST, admin-only `manage_options` readiness scorecard)
 */

use CNM\Dashboard\App\Controllers\OpsHealthController;

if (!isset($router)) {
    return;
}

// 1. Public Lightweight Liveness & Readiness Probes (zero secrets / zero PII)
$router->web('/healthz', OpsHealthController::class . '@healthzWeb');
$router->web('/readyz', OpsHealthController::class . '@readyzWeb');

// 2. Administrator-Only Production Preflight Checklist REST Endpoint (`manage_options`)
$router->get('/ops/preflight', OpsHealthController::class . '@getPreflightRest');
