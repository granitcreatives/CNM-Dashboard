<?php
/**
 * Admin Core REST Routes (Overview KPIs, Student 360° Dossier, Notes/Tags, Saved Segments, Bulk CRM Actions)
 *
 * All routes under `/admin/*` are automatically enforced by Router's `'admin'` route-group
 * (`manage_options` + disabled-account fail-closed) in addition to explicit controller capability/nonce checks.
 *
 * @var \CNM\Dashboard\Routing\Router $router
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\App\Controllers\AdminController;

$router->group(['prefix' => '/admin', 'permission' => 'admin'], static function ($router): void {
    $router->get('/students/{id}/dossier', AdminController::class . '@getStudentDossier');
    $router->post('/students/{id}/notes', AdminController::class . '@addStudentNote');
    $router->delete('/students/{id}/notes/{note_id}', AdminController::class . '@deleteStudentNote');
    $router->post('/students/{id}/tags', AdminController::class . '@addStudentTag');
    $router->delete('/students/{id}/tags/{tag_slug}', AdminController::class . '@removeStudentTag');
    $router->post('/students/{id}/follow-up', AdminController::class . '@createStudentFollowUpTask');

    $router->get('/segments', AdminController::class . '@listSavedSegments');
    $router->post('/segments', AdminController::class . '@saveSegment');
    $router->delete('/segments/{id}', AdminController::class . '@deleteSegment');

    $router->post('/bulk/enrol', AdminController::class . '@bulkEnrol');
    $router->post('/bulk/tag', AdminController::class . '@bulkTag');
    $router->post('/bulk/stage-message', AdminController::class . '@bulkStageMessage');
});
