<?php
declare(strict_types=1);

/**
 * Media, Bulk Curriculum Importer, Notifications & Parent Portal Operations Routes
 *
 * Included by RouteServiceProvider (`$router` is already in scope).
 */

use CNM\Dashboard\App\Controllers\BulkImportAdminController;
use CNM\Dashboard\App\Controllers\DashboardController;
use CNM\Dashboard\App\Controllers\NotificationController;

if (!isset($router)) {
    return;
}

// 1. Admin Bulk Curriculum Importer & Direct Cloud Upload Presigned Targets (manage_options)
$router->post('/courses/admin/bulk-import/preview', BulkImportAdminController::class . '@preview');
$router->post('/courses/admin/bulk-import/commit', BulkImportAdminController::class . '@commit');
$router->get('/courses/admin/bulk-import/template', BulkImportAdminController::class . '@template');
$router->post('/courses/admin/media/presigned-upload', BulkImportAdminController::class . '@presignedUpload');

// 2. Live In-App Notification Inbox API (strict recipient_id === current user ownership)
$router->get('/notifications', NotificationController::class . '@index');
$router->get('/notifications/unread-count', NotificationController::class . '@unreadCount');
$router->post('/notifications/read-all', NotificationController::class . '@markAllRead');
$router->post('/notifications/{id}/read', NotificationController::class . '@markRead');

// 3. Parent Portal Multi-Child Share-Code Linking
$router->post('/parent/link-child', DashboardController::class . '@linkChild');
