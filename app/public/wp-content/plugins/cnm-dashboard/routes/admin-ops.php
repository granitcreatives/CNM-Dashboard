<?php
declare(strict_types=1);

/**
 * Wave-2 Admin Ops Routes:
 * - Doubt SLA, Auto-Routing, Escalation & Audit (A05)
 * - Broadcast & Comms Centre — Staged Adapters Only (A07)
 * - Commerce Coupons, Fee Instalments & GSTR Reports (A06)
 * - Server-side CSV/JSON Reporting, Cohort Analytics & Schedules (A08)
 * - Content Workflow, Revisions & Cohort Batches / Timetables (A04)
 *
 * Included by RouteServiceProvider (`$router` is already in scope).
 */

use CNM\Dashboard\App\Controllers\AdminCommsController;
use CNM\Dashboard\App\Controllers\AdminReportingController;
use CNM\Dashboard\App\Controllers\BatchAdminController;
use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\App\Controllers\CourseAdminController;
use CNM\Dashboard\App\Controllers\DoubtController;
use CNM\Dashboard\Routing\Middleware\BatchManagerRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\CounsellorRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\FinanceRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Services\Auth\AuthorizationService;

if (!isset($router)) {
    return;
}

$canCurriculum = static function (): bool {
    if (!is_user_logged_in() || get_user_meta(get_current_user_id(), 'cnm_account_disabled', true)) {
        return false;
    }
    return method_exists(AuthorizationService::class, 'canManageCurriculum')
        ? AuthorizationService::canManageCurriculum()
        : (current_user_can('manage_options') || current_user_can('manage_cnm_curriculum'));
};

$canCommerce = static function (): bool {
    if (!is_user_logged_in() || get_user_meta(get_current_user_id(), 'cnm_account_disabled', true)) {
        return false;
    }
    return method_exists(AuthorizationService::class, 'canManageCommerce')
        ? AuthorizationService::canManageCommerce()
        : (current_user_can('manage_options') || current_user_can('manage_cnm_commerce'));
};

$canComms = static function (): bool {
    if (!is_user_logged_in() || get_user_meta(get_current_user_id(), 'cnm_account_disabled', true)) {
        return false;
    }
    return method_exists(AuthorizationService::class, 'canManageComms')
        ? AuthorizationService::canManageComms()
        : (current_user_can('manage_options') || current_user_can('manage_cnm_counselling'));
};

$canReports = static function (): bool {
    if (!is_user_logged_in() || get_user_meta(get_current_user_id(), 'cnm_account_disabled', true)) {
        return false;
    }
    return method_exists(AuthorizationService::class, 'canManageReports')
        ? AuthorizationService::canManageReports()
        : (current_user_can('manage_options') || current_user_can('manage_cnm_reports') || current_user_can('manage_cnm_commerce'));
};

$canBatches = static function (): bool {
    if (!is_user_logged_in() || get_user_meta(get_current_user_id(), 'cnm_account_disabled', true)) {
        return false;
    }
    return method_exists(AuthorizationService::class, 'canManageBatches')
        ? AuthorizationService::canManageBatches()
        : (current_user_can('manage_options') || current_user_can('manage_cnm_batches') || current_user_can('manage_cnm_curriculum'));
};

// 1. Doubt SLA, Priority, Routing & Escalation (staff_doubts)
$router->post('/courses/admin/doubts/{id}/priority', DoubtController::class . '@adminUpdatePriority', 'staff_doubts');
$router->post('/courses/admin/doubts/{id}/escalate', DoubtController::class . '@adminEscalate', 'staff_doubts');
$router->post('/courses/admin/doubts/run-sla-escalation', DoubtController::class . '@adminRunSlaEscalation', 'staff_doubts');
$router->get('/courses/admin/doubts/{id}/audit', DoubtController::class . '@adminGetDoubtAudit', 'staff_doubts');
$router->get('/courses/admin/doubts/routing-rules', DoubtController::class . '@adminListRoutingRules', 'staff_doubts');
$router->post('/courses/admin/doubts/routing-rules', DoubtController::class . '@adminSaveRoutingRule', 'staff_doubts');

// 2. Broadcast & Comms Centre (/admin/comms — Staged Adapters Only)
$router->web('/admin/comms', AdminCommsController::class . '@showAdminCommsWeb', [
    LoginMiddleware::class,
    CounsellorRoleMiddleware::class,
]);
$router->get('/admin/comms/campaigns', AdminCommsController::class . '@listCampaigns', $canComms);
$router->post('/admin/comms/preview', AdminCommsController::class . '@previewSegment', $canComms);
$router->post('/admin/comms/send', AdminCommsController::class . '@createOrDispatchCampaign', $canComms);
$router->post('/admin/comms/run-scheduled', AdminCommsController::class . '@runScheduled', $canComms);
$router->get('/admin/comms/logs', AdminCommsController::class . '@listLogs', $canComms);
$router->post('/admin/comms/logs/{id}/retry', AdminCommsController::class . '@retryLog', $canComms);

// 3. Commerce Coupons, Fee Instalments & GSTR Tax Report (A06)
$router->get('/commerce/admin/coupons', CommerceController::class . '@adminListCoupons', $canCommerce);
$router->post('/commerce/admin/coupons', CommerceController::class . '@adminSaveCoupon', $canCommerce);
$router->post('/commerce/admin/coupons/{id}/toggle', CommerceController::class . '@adminToggleCoupon', $canCommerce);
$router->get('/commerce/admin/instalments', CommerceController::class . '@adminListInstalments', $canCommerce);
$router->post('/commerce/admin/instalments', CommerceController::class . '@adminCreateInstalmentPlan', $canCommerce);
$router->post('/commerce/admin/instalments/{id}/mark-paid', CommerceController::class . '@adminMarkInstalmentPaid', $canCommerce);
$router->get('/commerce/admin/gst-report', CommerceController::class . '@adminGstReport', $canCommerce);

// 4. Reporting, Formula-Safe CSV Exports & Scheduled Digests (/admin/reports — A08)
$router->web('/admin/reports', AdminReportingController::class . '@showAdminReportsWeb', [
    LoginMiddleware::class,
    FinanceRoleMiddleware::class,
]);
$router->get('/admin/reports/export', AdminReportingController::class . '@exportReport', $canReports);
$router->get('/admin/reports/cohort-analytics', AdminReportingController::class . '@getCohortAnalytics', $canReports);
$router->get('/admin/reports/schedules', AdminReportingController::class . '@listSchedules', $canReports);
$router->post('/admin/reports/schedules', AdminReportingController::class . '@saveSchedule', $canReports);
$router->post('/admin/reports/schedules/{id}/run', AdminReportingController::class . '@runSchedule', $canReports);
$router->delete('/admin/reports/schedules/{id}', AdminReportingController::class . '@deleteSchedule', $canReports);

// 5. Content Versioning, Editorial Review Workflow & Scheduled Publish (A04)
$router->post('/courses/lessons/{id}/submit-review', CourseAdminController::class . '@submitLessonForReview', $canCurriculum);
$router->post('/courses/lessons/{id}/approve-publish', CourseAdminController::class . '@approveAndPublishLesson', $canCurriculum);
$router->post('/courses/admin/publish-scheduled', CourseAdminController::class . '@publishScheduledLessons', $canCurriculum);
$router->get('/courses/admin/revisions/{entity_type}/{id}', CourseAdminController::class . '@listEntityRevisions', $canCurriculum);
$router->post('/courses/admin/revisions/{revision_id}/rollback', CourseAdminController::class . '@rollbackEntityRevision', $canCurriculum);

// 6. Batch / Cohort Management & Timetable Slots (/admin/batches — A04)
$router->web('/admin/batches', BatchAdminController::class . '@showAdminBatchesWeb', [
    LoginMiddleware::class,
    BatchManagerRoleMiddleware::class,
]);
$router->get('/admin/batches/list', BatchAdminController::class . '@listBatches', $canBatches);
$router->post('/admin/batches', BatchAdminController::class . '@saveBatch', $canBatches);
$router->get('/admin/batches/{id}', BatchAdminController::class . '@getBatchDetail', $canBatches);
$router->post('/admin/batches/{id}/enroll', BatchAdminController::class . '@enrollStudent', $canBatches);
$router->post('/admin/batches/{id}/timetable', BatchAdminController::class . '@saveTimetableSlot', $canBatches);
$router->delete('/admin/batches/timetable/{slot_id}', BatchAdminController::class . '@deleteTimetableSlot', $canBatches);
