<?php
declare(strict_types=1);

/**
 * High-Yield JEE/NEET PYQ Starter Pack Seeder Admin Route
 *
 * Included by RouteServiceProvider (`$router` is already in scope).
 */

use CNM\Dashboard\App\Controllers\BulkImportAdminController;

if (!isset($router)) {
    return;
}

// 1-Click Idempotent 64-Question High-Yield PYQ Starter Pack Seeder (manage_options)
$router->post('/courses/admin/bulk-import/seed-starter-pyq-pack', BulkImportAdminController::class . '@seedStarterPyqPack');

// Honest Pilot 35-Chapter Content Readiness Audit & 1-Click Study Pack Provisioner (manage_options)
$router->get('/courses/admin/pilot-readiness', BulkImportAdminController::class . '@pilotReadiness');
$router->post('/courses/admin/provision-pilot-study-packs', BulkImportAdminController::class . '@provisionPilotStudyPacks');
