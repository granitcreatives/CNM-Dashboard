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
$router->web('/admin/courses', 'CNM\\Dashboard\\App\\Controllers\\CourseAdminController@showCurriculumAdminWeb', [
    LoginMiddleware::class,
    AdminRoleMiddleware::class
]);

// 6. Universal Tool API endpoints (RISE, REWIRE, REFOCUS tools)
$router->get('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@loadState');
$router->post('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveState');
$router->delete('/tools/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@softDeleteState');
$router->post('/tools/recover', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@recoverState');
$router->get('/tools/history', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getToolHistory');
$router->get('/dashboard/recommendation', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getRecommendation');
$router->get('/operator/profile', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getOperatorProfile');
$router->get('/progress/radar', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getProgressRadar');
$router->get('/blueprint/state', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getBlueprintState');
$router->post('/blueprint/draft', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@generateBlueprintDraft');
$router->post('/blueprint/save', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveBlueprint');
$router->post('/blueprint/publish', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@publishBlueprintToPlanner');

// 7. Review Queue API endpoints (Weekly Power Planner Integration)
$router->get('/review-queue/items', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getReviewQueueItems');
$router->post('/review-queue/items', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveReviewQueueItem');
$router->post('/review-queue/archive', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@archiveReviewQueueItem');
$router->post('/review-queue/review', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@recordReviewRecall');
$router->post('/review-queue/schedule-task', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@scheduleReviewPlannerTask');

// 8. Mock Autopsy API endpoints (REFOCUS Mock Autopsy V1)
$router->get('/mock-autopsy/tests', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getMockAutopsyTests');
$router->get('/mock-autopsy/detail', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@getMockAutopsyDetail');
$router->post('/mock-autopsy/entry', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveMockAutopsyEntry');
$router->delete('/mock-autopsy/entry', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@deleteMockAutopsyEntry');
$router->post('/mock-autopsy/status', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@updateMockAutopsyStatus');
$router->post('/mock-autopsy/followup', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@saveMockAutopsyFollowup');
$router->post('/mock-autopsy/schedule-task', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@scheduleMockAutopsyPlannerTask');
$router->post('/mock-autopsy/add-to-review-queue', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@addMockAutopsyToReviewQueue');


// 9. LMS Course Admin API Endpoints
$router->get('/courses/admin/all', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@listAll');
$router->get('/courses/admin/student-progress/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getStudentProgress');
$router->get('/courses/admin/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getCourseTree');
$router->post('/courses', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@createCourse');
$router->post('/courses/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateCourse');
$router->put('/courses/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateCourse');
$router->delete('/courses/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteCourse');
$router->post('/courses/{id}/sections', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@createSection');
$router->post('/courses/sections/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateSection');
$router->put('/courses/sections/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateSection');
$router->delete('/courses/sections/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteSection');
$router->post('/courses/{id}/lessons', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@createLesson');
$router->post('/courses/lessons/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateLesson');
$router->put('/courses/lessons/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@updateLesson');
$router->delete('/courses/lessons/{id}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLesson');

// 10. LMS Student Learning API Endpoints
$router->get('/courses/catalogue', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@catalogue');
$router->get('/courses/{id}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@courseDetail');
$router->get('/courses/lessons/{id}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@lessonView');
$router->post('/courses/lessons/{id}/session', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@requestPlaybackSession');
$router->get('/courses/lessons/{id}/media', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@mediaStream');
$router->post('/courses/lessons/{id}/progress', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveProgress');
$router->post('/courses/lessons/{id}/complete', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@completeLesson');

// 11. LMS Student Web Page Routes
$router->web('/dashboard/courses', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showCatalogueWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/lesson/{id}', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showLessonWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
