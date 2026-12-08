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
use CNM\Dashboard\App\Controllers\ParentPortalController;
use CNM\Dashboard\Routing\Middleware\GuestMiddleware;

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

// 3. Parent Portal Multi-Child Share-Code Linking & Wave-2 Parent OS Endpoints
$router->web('/parent/signup', ParentPortalController::class . '@showParentOtpSignupWeb', [
    GuestMiddleware::class,
]);
$router->post('/parent/otp/send', ParentPortalController::class . '@sendParentOtp', 'public');
$router->post('/parent/otp/verify', ParentPortalController::class . '@verifyParentOtp', 'public');

$router->post('/parent/link-child', DashboardController::class . '@linkChild', 'parent_only');
$router->post('/parent/link-request', ParentPortalController::class . '@createLinkRequest', 'parent_only');
$router->post('/parent/unlink-child', ParentPortalController::class . '@unlinkChild', 'parent_only');
$router->post('/parent/callback-request', ParentPortalController::class . '@requestCallback', 'parent_only');
$router->post('/parent/ptm-booking', ParentPortalController::class . '@bookPtm', 'parent_only');
$router->get('/parent/ptm-booking', ParentPortalController::class . '@listBookings', 'parent_only');
$router->post('/parent/notification-prefs', ParentPortalController::class . '@saveNotificationPrefs', 'parent_only');
$router->post('/parent/preferences/lang', ParentPortalController::class . '@updateParentLanguage', 'parent_only');
$router->get('/parent/notifications', ParentPortalController::class . '@getNotificationLogs', 'parent_only');
$router->post('/parent/digest/run', ParentPortalController::class . '@runDigestNow', 'parent_only');

// 4. Student "Who can see my data" Parent Link Approval & Revocation (student-only; parents 403)
$router->get('/student/parent-links', ParentPortalController::class . '@getStudentParentLinks', 'student_private');
$router->post('/student/parent-links/generate-code', ParentPortalController::class . '@generateStudentShareCode', 'student_private');
$router->post('/student/parent-links/{id}/approve', ParentPortalController::class . '@approveParentLink', 'student_private');
$router->post('/student/parent-links/{id}/reject', ParentPortalController::class . '@rejectParentLink', 'student_private');
$router->post('/student/parent-links/{id}/revoke', ParentPortalController::class . '@revokeParentLink', 'student_private');
