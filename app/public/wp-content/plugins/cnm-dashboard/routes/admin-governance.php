<?php
declare(strict_types=1);

/**
 * Wave-2 Admin Governance Routes: Audit Trail, Outbox/Cron Queue Monitor, Error Diagnostics & Ops Alerts.
 *
 * Included by RouteServiceProvider (`$router` is already in scope).
 */

use CNM\Dashboard\App\Controllers\OpsHealthController;
use CNM\Dashboard\Routing\Middleware\AuditRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\OpsAdminRoleMiddleware;

if (!isset($router)) {
    return;
}

// 1. Web Consoles
$router->web('/admin/audit', OpsHealthController::class . '@auditLogAdminWeb', [
    LoginMiddleware::class,
    AuditRoleMiddleware::class,
]);
$router->web('/admin/queues', OpsHealthController::class . '@queuesAdminWeb', [
    LoginMiddleware::class,
    OpsAdminRoleMiddleware::class,
]);

// 2. REST API Endpoints (Router enforces staff_audit / staff_queues + controller enforces cap + nonce)
$router->get('/ops/audit', OpsHealthController::class . '@getAuditLogRest');
$router->get('/ops/audit/export', OpsHealthController::class . '@exportAuditLogCsvRest');

$router->get('/ops/queues', OpsHealthController::class . '@getQueuesRest');
$router->post('/ops/queues/replay', OpsHealthController::class . '@replayQueueRest');
$router->post('/ops/queues/run-worker', OpsHealthController::class . '@runQueueWorkerRest');
$router->post('/ops/queues/release-leases', OpsHealthController::class . '@releaseStaleLeasesRest');

$router->get('/ops/errors', OpsHealthController::class . '@getErrorMonitorRest');
$router->get('/ops/alerts', OpsHealthController::class . '@getOpsAlertsRest');
