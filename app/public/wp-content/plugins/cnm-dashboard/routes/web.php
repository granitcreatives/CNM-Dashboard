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
use CNM\Dashboard\Routing\Middleware\BatchManagerRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\ContentEditorRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\DoubtStaffRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\CrmStaffRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\FinanceRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\MentorRoleMiddleware;
use CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware;

// 1. Guest Auth Pages (Redirect to dashboard/parent if already logged in)
$router->web('/login', 'CNM\\Dashboard\\App\\Controllers\\AuthController@login', [GuestMiddleware::class]);
$router->web('/register', 'CNM\\Dashboard\\App\\Controllers\\AuthController@register', [GuestMiddleware::class]);
$router->web('/signup', 'CNM\\Dashboard\\App\\Controllers\\AuthController@register', [GuestMiddleware::class]);
$router->web('/forgot-password', 'CNM\\Dashboard\\App\\Controllers\\AuthController@forgotPassword', [GuestMiddleware::class]);
$router->web('/reset-password', 'CNM\\Dashboard\\App\\Controllers\\AuthController@resetPassword', [GuestMiddleware::class]);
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

// Test Management Scorecard & History Web Routes (/tests/history MUST precede /tests/{id})
$router->web('/tests/history', \CNM\Dashboard\Modules\TestManagement\Controllers\TestController::class . '@renderHistoryPage', [
    LoginMiddleware::class,
    ProductAccessMiddleware::class . ':rise,refocus'
]);
$router->web('/tests/{id:\d+}', \CNM\Dashboard\Modules\TestManagement\Controllers\TestController::class . '@renderDetailsPage', [
    LoginMiddleware::class,
    ProductAccessMiddleware::class . ':rise,refocus'
]);
$router->web('/dashboard/tests/{id:\d+}', \CNM\Dashboard\Modules\TestManagement\Controllers\TestController::class . '@renderDetailsPage', [
    LoginMiddleware::class,
    ProductAccessMiddleware::class . ':rise,refocus'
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
    ContentEditorRoleMiddleware::class
]);
$router->get('/admin/omnibar', \CNM\Dashboard\App\Controllers\AdminController::class . '@omnibarSearch');

// Support same-origin cookie auth alongside X-WP-Nonce on read-only GET /admin/omnibar strictly for manage_options admins
add_filter('rest_authentication_errors', static function ($result) {
    if (!empty($result)) {
        return $result;
    }

    $hasRestNonce = isset($_REQUEST['_wpnonce']) || isset($_SERVER['HTTP_X_WP_NONCE']);
    if ($hasRestNonce) {
        return $result;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $reqPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
    $restRoute = isset($_GET['rest_route']) && is_scalar($_GET['rest_route']) ? (string) $_GET['rest_route'] : '';
    $isOmnibarGet = ($method === 'GET') && (
        preg_match('#/wp-json/cnm-dashboard/v1/admin/omnibar/?$#', $reqPath) === 1
        || preg_match('#^/?cnm-dashboard/v1/admin/omnibar/?$#', $restRoute) === 1
    );
    if (!$isOmnibarGet) {
        return $result;
    }

    // Enforce same-origin safety when authenticating via cookie without X-WP-Nonce
    $secFetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($secFetchSite === 'cross-site') {
        return $result;
    }
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $originHost = strtolower((string) (parse_url((string) $_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) ?: ''));
        $siteHost = strtolower((string) (parse_url(home_url(), PHP_URL_HOST) ?: ''));
        if ($originHost === '' || ($siteHost !== '' && $originHost !== $siteHost)) {
            return $result;
        }
    }

    $uid = (int) get_current_user_id();
    if ($uid <= 0 && function_exists('wp_validate_auth_cookie')) {
        $uid = (int) wp_validate_auth_cookie('', 'logged_in');
    }
    if ($uid <= 0) {
        return $result;
    }

    if (get_user_meta($uid, 'cnm_account_disabled', true)) {
        return new \WP_Error('cnm_account_disabled', 'Your account has been disabled.', ['status' => 403]);
    }

    if (!user_can($uid, 'manage_options')) {
        return new \WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
    }

    wp_set_current_user($uid);
    return true;
}, 90);

// 6. Universal Tool API endpoints (RISE, REWIRE, REFOCUS tools)
$router->post('/today/task-toggle', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@toggleTodayTask');
$router->post('/today/reschedule-task', \CNM\Dashboard\App\Controllers\UniversalToolController::class . '@rescheduleTodayTask');

// Connected REFOCUS Planning Journey REST Endpoints
$router->get('/plan/full', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@getFullPlan');
$router->post('/plan/task/create', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@createTask');
$router->post('/plan/task/update', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@updateTask');
$router->post('/plan/task/complete', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@recordCompletion');
$router->post('/plan/task/reopen', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@reopenTask');
$router->post('/plan/task/reschedule', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@rescheduleTask');
$router->post('/plan/task/cancel', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@cancelTask');
$router->post('/plan/roadmap/save', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@saveRoadmap');
$router->post('/plan/review/save', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@saveWeeklyReview');
$router->post('/plan/availability/save', \CNM\Dashboard\App\Controllers\RefocusPlanController::class . '@saveAvailability');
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
$router->get('/courses/admin/taxonomy', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getAcademicTaxonomy');
$router->get('/courses/admin/published-lessons', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getPublishedLessons');
$router->post('/courses/admin/provision-canonical-chapters', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@provisionCanonicalChapters');
$router->post('/courses/admin/sections/{id}/quick-content', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@saveSectionQuickContent');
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
$router->post('/courses/lessons/{id}/resource', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@uploadLessonResource');
$router->delete('/courses/lessons/{id}/resource', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLessonResource');
$router->get('/courses/admin/upload-limits', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getUploadLimits');
$router->post('/courses/lessons/{id}/publish', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@publishLesson');
$router->post('/courses/lessons/{id}/unpublish', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@unpublishLesson');
$router->post('/courses/lessons/{id}/media-upload', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@uploadLessonMedia');
$router->post('/courses/lessons/{id}/captions', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@uploadLessonCaptions');
$router->delete('/courses/lessons/{id}/captions', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLessonCaptions');
$router->post('/courses/lessons/{id}/visuals', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@uploadLessonVisual');
$router->delete('/courses/lessons/{id}/visuals/{visualId}', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLessonVisual');
$router->post('/courses/lessons/{id}/formula-chart', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@saveLessonFormulaChart');
$router->delete('/courses/lessons/{id}/formula-chart', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLessonFormulaChart');
$router->post('/courses/lessons/{id}/handbook', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@saveLessonHandbook');
$router->delete('/courses/lessons/{id}/handbook', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@deleteLessonHandbook');
$router->post('/courses/lessons/{id}/outline', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@saveLessonOutline');
$router->get('/courses/lessons/{id}/checkpoint', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@getLessonCheckpoint');
$router->post('/courses/lessons/{id}/checkpoint', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@saveLessonCheckpoint');
$router->post('/courses/checkpoints/{id}/publish', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@publishCheckpoint');
$router->post('/courses/checkpoints/{id}/unpublish', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@unpublishCheckpoint');

// 10. LMS Student Learning API Endpoints
$router->get('/courses/catalogue', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@catalogue');
$router->get('/courses/library', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getConceptLibrary');
$router->get('/courses/revisit', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getRevisitList');
$router->get('/courses/lessons/{id}/understanding', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonUnderstanding');
$router->post('/courses/lessons/{id}/understanding', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveLessonUnderstanding');
$router->get('/courses/{id}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@courseDetail');
$router->get('/courses/lessons/{id}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@lessonView');
$router->get('/courses/lessons/{id}/supplements', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonSupplements');
$router->get('/courses/lessons/{id}/resource', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonResource');
$router->post('/courses/lessons/{id}/session', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@requestPlaybackSession');
$router->get('/courses/lessons/{id}/media', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@mediaStream');
$router->post('/courses/lessons/{id}/progress', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveProgress');
$router->post('/courses/lessons/{id}/complete', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@completeLesson');
$router->get('/courses/lessons/{id}/note', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonNote');
$router->post('/courses/lessons/{id}/note', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveLessonNote');
$router->get('/courses/lessons/{id}/bookmarks', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getBookmarks');
$router->post('/courses/lessons/{id}/bookmarks', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveBookmark');
$router->post('/courses/lessons/{id}/bookmarks/{bookmarkId}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@updateBookmark');
$router->delete('/courses/lessons/{id}/bookmarks/{bookmarkId}', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@deleteBookmark');
$router->get('/courses/lessons/{id}/exploration', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonExploration');
$router->post('/courses/lessons/{id}/exploration/predict', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveExplorationPrediction');
$router->post('/courses/lessons/{id}/exploration/explore', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveExplorationModel');
$router->post('/courses/lessons/{id}/exploration/explain', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveExplorationExplanation');
$router->post('/courses/lessons/{id}/exploration/reflect', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveExplorationReflection');
$router->get('/courses/lessons/{id}/checkpoint/student', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@getLessonCheckpoint');
$router->post('/courses/checkpoints/{id}/save', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@saveCheckpointProgress');
$router->post('/courses/checkpoints/{id}/submit', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@submitCheckpoint');
$router->post('/courses/checkpoints/{id}/retake', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@retakeCheckpoint');
$router->post('/courses/checkpoints/mistake/add-to-revision', \CNM\Dashboard\App\Controllers\CourseStudentController::class . '@addCheckpointMistakeToRevision');
// REINFORCE academic loop (independent attempt vs assisted vs solution-viewed, mistake capture, reassessment)
$router->post('/practice/answer', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@recordAnswer');
$router->post('/practice/reveal', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@reveal');
$router->get('/practice/state', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@state');
$router->post('/practice/capture', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@capture');
$router->get('/practice/reassessments', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@reassessments');
$router->post('/practice/reassess', \CNM\Dashboard\App\Controllers\PracticeLoopController::class . '@reassess');

// 11. LMS Student Web Page Routes
$router->web('/dashboard/courses', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showCatalogueWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/library', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showConceptLibraryWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/revisit', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showRevisitListWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/doubts', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showDoubtsWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/lesson/{id}/captions.vtt', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@streamLessonCaptionsWeb', [
    LoginMiddleware::class
]);
$router->web('/dashboard/courses/lesson/{id}/visual/{visualId}', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@streamLessonVisualWeb', [
    LoginMiddleware::class
]);
$router->web('/dashboard/courses/lesson/{id}', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showLessonWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/lesson/{id}/resource', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@streamLessonResourceWeb', [
    LoginMiddleware::class
]);
$router->web('/dashboard/courses/{id}', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showCourseOutlineWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/courses/view/{id}', 'CNM\\Dashboard\\App\\Controllers\\CourseStudentController@showCourseOutlineWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);


// 12. Commerce & Admission REST API Endpoints
$router->get('/commerce/offers', \CNM\Dashboard\App\Controllers\CommerceController::class . '@getOffers');
$router->post('/commerce/orders', \CNM\Dashboard\App\Controllers\CommerceController::class . '@createOrder');
$router->post('/commerce/orders/{id}/verify-browser-callback', \CNM\Dashboard\App\Controllers\CommerceController::class . '@verifyBrowserCallback');
$router->post('/commerce/webhook', \CNM\Dashboard\App\Controllers\CommerceController::class . '@handleWebhook');
$router->get('/commerce/admin/orders', \CNM\Dashboard\App\Controllers\CommerceController::class . '@adminListOrders');
$router->post('/commerce/admin/orders/{id}/retry-admission', \CNM\Dashboard\App\Controllers\CommerceController::class . '@adminRetryAdmission');
$router->post('/commerce/admin/orders/{id}/retry-post-processing', \CNM\Dashboard\App\Controllers\CommerceController::class . '@adminRetryPostProcessing');

// 13. Commerce Web Page Routes
$router->web('/checkout', 'CNM\\Dashboard\\App\\Controllers\\CommerceController@showCheckoutWeb');
$router->web('/checkout/result/{order_number}', 'CNM\\Dashboard\\App\\Controllers\\CommerceController@showOrderResultWeb', [
    LoginMiddleware::class,
]);
$router->web('/admin/orders', 'CNM\\Dashboard\\App\\Controllers\\CommerceController@showAdminOrdersWeb', [
    LoginMiddleware::class,
    FinanceRoleMiddleware::class,
]);


// 14. Learning Ledger & Journey REST API Endpoints
$router->get('/journey', \CNM\Dashboard\Journey\JourneyController::class . '@getTimeline');
$router->get('/journey/recent', \CNM\Dashboard\Journey\JourneyController::class . '@getRecentEvents');
$router->get('/journey/summary', \CNM\Dashboard\Journey\JourneyController::class . '@getSummary');
$router->get('/journey/{id}', \CNM\Dashboard\Journey\JourneyController::class . '@getCorrelation');


// 15. Doubt Resolution REST API & Web Routes
$router->post('/courses/doubts/submit', \CNM\Dashboard\App\Controllers\DoubtController::class . '@submitDoubt');
$router->post('/courses/doubts/reconcile', \CNM\Dashboard\App\Controllers\DoubtController::class . '@reconcileDoubt');
$router->get('/courses/doubts/my', \CNM\Dashboard\App\Controllers\DoubtController::class . '@myDoubts');
$router->get('/courses/doubts/lesson/{id}', \CNM\Dashboard\App\Controllers\DoubtController::class . '@getDoubtsForLesson');
$router->get('/courses/lessons/{id}/doubt-drafts', \CNM\Dashboard\App\Controllers\DoubtController::class . '@getLessonDrafts');
$router->post('/courses/lessons/{id}/doubt-drafts', \CNM\Dashboard\App\Controllers\DoubtController::class . '@saveLessonDraft');
$router->delete('/courses/lessons/{id}/doubt-drafts/{draftUid}', \CNM\Dashboard\App\Controllers\DoubtController::class . '@deleteLessonDraft');
$router->post('/courses/lessons/{id}/doubt-drafts/{draftUid}/delete', \CNM\Dashboard\App\Controllers\DoubtController::class . '@deleteLessonDraft');
$router->get('/courses/doubts/{id}', \CNM\Dashboard\App\Controllers\DoubtController::class . '@getDoubt');
$router->post('/courses/doubts/{id}/reply', \CNM\Dashboard\App\Controllers\DoubtController::class . '@replyDoubt');
$router->post('/courses/doubts/{id}/resolve', \CNM\Dashboard\App\Controllers\DoubtController::class . '@resolveDoubt');
$router->post('/courses/doubts/{id}/reopen', \CNM\Dashboard\App\Controllers\DoubtController::class . '@reopenDoubt');
$router->get('/courses/admin/doubts/inbox', \CNM\Dashboard\App\Controllers\DoubtController::class . '@adminInbox');
$router->post('/courses/admin/doubts/{id}/assign', \CNM\Dashboard\App\Controllers\DoubtController::class . '@adminAssign');

$router->web('/admin/doubts', 'CNM\\Dashboard\\App\\Controllers\\DoubtController@showAdminDoubtsWeb', [
    LoginMiddleware::class,
    DoubtStaffRoleMiddleware::class
]);

// 16. CRM Unified Identity & Workbook Import REST API & Web Routes
$router->get('/courses/admin/identities', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminListIdentities');
$router->get('/courses/admin/identities/crm/sync-status', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminGetCrmSyncStatus');
$router->post('/courses/admin/identities/crm/retry-sync', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminRetryCrmSync');
$router->post('/courses/admin/identities/{id}/resolve-ambiguous-lead', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminResolveAmbiguousLead');
$router->post('/courses/admin/identities/{id}/assign-mentor', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminAssignMentor');
$router->get('/courses/admin/identities/{id}', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminGetIdentity');
$router->get('/courses/admin/staff-tasks', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminListStaffTasks');
$router->post('/courses/admin/staff-tasks/{id}/complete', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminCompleteStaffTask');
$router->post('/courses/admin/staff-tasks/{id}/assign-owner', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminAssignTaskOwner');
$router->get('/onboarding/checklist', \CNM\Dashboard\App\Controllers\OnboardingController::class . '@getChecklist');
$router->post('/courses/admin/identities/link-student', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminLinkStudent');
$router->post('/courses/admin/identities/import/preview', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminImportPreview');
$router->post('/courses/admin/identities/import/resolve', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminImportResolve');
$router->post('/courses/admin/identities/import/commit', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminImportCommit');
$router->get('/courses/admin/identities/import/batches', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminListImportBatches');
$router->get('/courses/admin/identities/import/batches/{id}', \CNM\Dashboard\App\Controllers\IdentityController::class . '@adminGetImportBatch');

$router->web('/admin/identities', 'CNM\\Dashboard\\App\\Controllers\\IdentityController@showAdminIdentitiesWeb', [
    LoginMiddleware::class,
    CrmStaffRoleMiddleware::class
]);

// 17. Live Sessions & Webinars REST API & Web Routes
$router->post('/live-sessions/admin', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@createSession');
$router->get('/live-sessions/admin', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@listSessions');
$router->get('/live-sessions/admin/{id}', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@getSession');
$router->put('/live-sessions/admin/{id}', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@updateSession');
$router->post('/live-sessions/admin/{id}/cancel', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@cancelSession');
$router->get('/live-sessions/admin/{id}/registrations', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@listRegistrations');
$router->post('/live-sessions/admin/{id}/attendance', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@markAttendance');
$router->get('/live-sessions/admin/{id}/attendance', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@listAttendance');
$router->post('/live-sessions/admin/{id}/recording', \CNM\Dashboard\App\Controllers\LiveSessionAdminController::class . '@updateRecording');

$router->get('/live-sessions/upcoming', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@listUpcoming');
$router->get('/live-sessions/{id}', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@getSessionDetail');
$router->post('/live-sessions/{id}/register', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@register');
$router->post('/live-sessions/{id}/cancel-registration', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@cancelRegistration');
$router->get('/live-sessions/{id}/join', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@getJoinLink');
$router->get('/live-sessions/{id}/recording', \CNM\Dashboard\App\Controllers\LiveSessionStudentController::class . '@getRecording');

$router->web('/admin/live-sessions', 'CNM\\Dashboard\\App\\Controllers\\LiveSessionAdminController@showAdminLiveSessionsWeb', [
    LoginMiddleware::class,
    BatchManagerRoleMiddleware::class
]);
$router->web('/dashboard/live-sessions', 'CNM\\Dashboard\\App\\Controllers\\LiveSessionStudentController@showStudentLiveSessionsWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);

// 18. Connected Mentor / Tutor Workflows REST API & Web Routes
$router->post('/mentoring/reviews/share', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@shareReview');
$router->post('/mentoring/suggestions/{id}/add-to-plan', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@addSuggestionToPlan');
$router->get('/mentoring/mentor/students', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@listAssignedStudents');
$router->get('/mentoring/mentor/students/{id}', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@getAssignedStudentDetail');
$router->post('/mentoring/mentor/reviews/{id}/feedback', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@submitFeedback');
$router->post('/mentoring/mentor/reviews/{id}/discussion', \CNM\Dashboard\App\Controllers\MentorWorkflowController::class . '@postMentorDiscussion');

$router->web('/admin/mentoring', 'CNM\\Dashboard\\App\\Controllers\\MentorWorkflowController@showMentorWorkspaceWeb', [
    LoginMiddleware::class,
    MentorRoleMiddleware::class
]);

// 19. REFOCUS Home (Overview) & Standalone Read-Only/Parent-Safe 90-Day Blueprint Web Routes
$router->web('/dashboard/refocus', 'CNM\\Dashboard\\App\\Controllers\\RefocusHomeController@showHomeWeb', [
    LoginMiddleware::class,
]);
$router->web('/dashboard/refocus/blueprint', 'CNM\\Dashboard\\App\\Controllers\\RefocusHomeController@showBlueprintWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/home', \CNM\Dashboard\App\Controllers\RefocusHomeController::class . '@getHomeData');

// 20. REFOCUS Rank Snapshot ("Topic readiness assessment") Web, REST & Curriculum Subtopic Authoring Routes
$router->web('/dashboard/refocus/rank-snapshot', 'CNM\\Dashboard\\App\\Controllers\\RefocusRankSnapshotController@showRankSnapshotWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/rank-snapshot', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@getSnapshotData');
$router->post('/refocus/rank-snapshot/rate', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@rateItem');
$router->post('/refocus/rank-snapshot/clear', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@clearItem');
$router->post('/refocus/rank-snapshot/undo', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@undoClearItem');
$router->get('/refocus/rank-snapshot/evidence', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@getEvidenceDetail');
$router->get('/refocus/rank-snapshot/priorities-preview', \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class . '@getPrioritiesPreview');
$router->post('/courses/admin/taxonomy/chapter-subtopics', \CNM\Dashboard\App\Controllers\CourseAdminController::class . '@upsertChapterSubtopics');

// 21. REFOCUS Weekly Planner v1 Web & REST Routes (Canonical power_planner Store)
$router->web('/dashboard/refocus/weekly-planner', 'CNM\\Dashboard\\App\\Controllers\\RefocusWeeklyPlannerController@showWeeklyPlannerWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/weekly-planner', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@getPlannerData');
$router->post('/refocus/weekly-planner/task/create', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@createTask');
$router->post('/refocus/weekly-planner/task/update', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@updateTask');
$router->post('/refocus/weekly-planner/task/complete', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@completeTask');
$router->post('/refocus/weekly-planner/task/reopen', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@reopenTask');
$router->post('/refocus/weekly-planner/task/remove', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@removeTask');
$router->post('/refocus/weekly-planner/task/restore', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@restoreTask');
$router->post('/refocus/weekly-planner/availability', \CNM\Dashboard\App\Controllers\RefocusWeeklyPlannerController::class . '@saveAvailability');

// 22. REFOCUS Daily Missions v1 Web & REST Routes (Canonical power_planner Store)
$router->web('/dashboard/refocus/daily-missions', 'CNM\\Dashboard\\App\\Controllers\\RefocusDailyMissionsController@showDailyMissionsWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/daily-missions', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@getDailyMissionsData');
$router->post('/refocus/daily-missions/task/create', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@createTask');
$router->post('/refocus/daily-missions/task/update', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@updateTask');
$router->post('/refocus/daily-missions/task/outcome', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@recordOutcome');
$router->post('/refocus/daily-missions/task/reopen', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@reopenTask');
$router->post('/refocus/daily-missions/task/remove', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@removeTask');
$router->post('/refocus/daily-missions/task/restore', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@restoreTask');
$router->post('/refocus/daily-missions/availability', \CNM\Dashboard\App\Controllers\RefocusDailyMissionsController::class . '@saveAvailability');

// 23. REFOCUS Focus Blocks v1 Web & REST Routes (Server-Backed Focus Runtime + Canonical Mission Linkage)
$router->web('/dashboard/refocus/focus-blocks', 'CNM\\Dashboard\\App\\Controllers\\RefocusFocusBlocksController@showFocusBlocksWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/focus-blocks', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@getFocusBlocksData');
$router->post('/refocus/focus-blocks/session/start', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@startSession');
$router->post('/refocus/focus-blocks/session/heartbeat', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@heartbeatSession');
$router->post('/refocus/focus-blocks/session/claim-control', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@claimSessionControl');
$router->post('/refocus/focus-blocks/session/pause', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@pauseSession');
$router->post('/refocus/focus-blocks/session/resume', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@resumeSession');
$router->post('/refocus/focus-blocks/session/distraction', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@logDistraction');
$router->post('/refocus/focus-blocks/session/objective', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@updateSessionObjective');
$router->post('/refocus/focus-blocks/session/resolve-uncertain', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@resolveUncertainInterval');
$router->post('/refocus/focus-blocks/session/extend', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@extendSession');
$router->post('/refocus/focus-blocks/session/finish', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@finishSession');
$router->post('/refocus/focus-blocks/session/save', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@saveSession');
$router->post('/refocus/focus-blocks/session/reconcile-draft', \CNM\Dashboard\App\Controllers\RefocusFocusBlocksController::class . '@reconcileSavedSessionDraft');

// 24. REFOCUS Mock Autopsy v1 Web & REST Routes (REINFORCE Evidence + Reflection + Canonical Planner Linkage)
$router->web('/dashboard/refocus/mock-autopsy', 'CNM\\Dashboard\\App\\Controllers\\RefocusMockAutopsyController@showMockAutopsyWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/mock-autopsy', \CNM\Dashboard\App\Controllers\RefocusMockAutopsyController::class . '@getHomeData');
$router->get('/refocus/mock-autopsy/attempt', \CNM\Dashboard\App\Controllers\RefocusMockAutopsyController::class . '@getAttemptData');
$router->post('/refocus/mock-autopsy/question/save', \CNM\Dashboard\App\Controllers\RefocusMockAutopsyController::class . '@saveQuestionReview');
$router->post('/refocus/mock-autopsy/draft/save', \CNM\Dashboard\App\Controllers\RefocusMockAutopsyController::class . '@saveDraft');
$router->post('/refocus/mock-autopsy/corrections/apply', \CNM\Dashboard\App\Controllers\RefocusMockAutopsyController::class . '@applyCorrections');

// 25. REFOCUS Weekly Review & Mentorship v1 Web & REST Routes (Evidence + Reflection + Canonical Planner Adjustments + Mentor Sharing)
$router->web('/dashboard/refocus/weekly-review', 'CNM\\Dashboard\\App\\Controllers\\RefocusWeeklyReviewController@showWeeklyReviewWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/weekly-review', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@getWorkspace');
$router->post('/refocus/weekly-review/reflect', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@saveReflection');
$router->post('/refocus/weekly-review/proposals-draft', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@saveProposalsDraft');
$router->post('/refocus/weekly-review/apply', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@applyAdjustments');
$router->post('/refocus/weekly-review/amend', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@amendReview');
$router->get('/refocus/weekly-review/share-preview', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@previewShareWithMentor');
$router->post('/refocus/weekly-review/share-preview', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@previewShareWithMentor');
$router->post('/refocus/weekly-review/share', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@shareWithMentor');
$router->post('/refocus/weekly-review/mentor-proposal-action', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@respondToMentorProposal');
$router->post('/refocus/weekly-review/discussion', \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class . '@postStudentDiscussion');

// 26. REFOCUS Strategy Sessions v1 Web & REST Routes (Teaching Layer + Exercise/Application + Planner Handoff + Trial/Follow-Up)
$router->web('/dashboard/refocus/strategy-sessions', 'CNM\\Dashboard\\App\\Controllers\\RefocusStrategySessionsController@showStrategySessionsWeb', [
    LoginMiddleware::class,
]);
$router->web('/dashboard/refocus/strategy-sessions/{session_id}', 'CNM\\Dashboard\\App\\Controllers\\RefocusStrategySessionsController@showStrategySessionsWeb', [
    LoginMiddleware::class,
]);
$router->get('/refocus/strategy-sessions', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@getWorkspace');
$router->get('/refocus/strategy-sessions/session', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@getSessionWorkspace');
$router->get('/refocus/strategy-sessions/session/(?P<session_id>\d+)', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@getSessionWorkspace');
$router->get('/refocus/strategy-sessions/session/(?P<session_id>\d+)/captions\.vtt', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@streamCaptionsVtt');
$router->post('/refocus/strategy-sessions/author', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@authorSession');
$router->post('/refocus/strategy-sessions/playback', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@recordPlayback');
$router->post('/refocus/strategy-sessions/bookmark', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@saveBookmark');
$router->post('/refocus/strategy-sessions/doubt', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@submitDoubt');
$router->post('/refocus/strategy-sessions/exercise/save', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@saveExercise');
$router->post('/refocus/strategy-sessions/exercise/preview-task-change', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@previewTaskChange');
$router->post('/refocus/strategy-sessions/exercise/apply-task-change', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@applyTaskChange');
$router->post('/refocus/strategy-sessions/application/review-task-change', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@previewTaskChange');
$router->post('/refocus/strategy-sessions/application/apply-task-change', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@applyTaskChange');
$router->post('/refocus/strategy-sessions/application/mark-tried', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@markMethodTried');
$router->post('/refocus/strategy-sessions/application/follow-up', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@saveFollowUp');
$router->post('/refocus/strategy-sessions/application/stop', \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class . '@stopApplication');

// 27. REFOCUS Progress & Wins v1 Web & REST Routes (Overview + Win Vault + Activity History + Evidence Detail + Personal Wins/Annotations)
$router->web('/dashboard/refocus/progress-wins', 'CNM\\Dashboard\\App\\Controllers\\RefocusProgressWinsController@showPage', [
    LoginMiddleware::class,
]);
$router->web('/dashboard/refocus/progress-wins/auth-session', 'CNM\\Dashboard\\App\\Controllers\\RefocusProgressWinsController@checkAuthSession');
$router->get('/refocus/progress-wins', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@getWorkspace');
$router->get('/refocus/progress-wins/evidence', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@getEvidence');
$router->get('/refocus/progress-wins/action-status', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@getActionStatus');
$router->post('/refocus/progress-wins/action-cancel', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@cancelAction');
$router->post('/refocus/progress-wins/personal-win/create', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@createPersonalWin');
$router->post('/refocus/progress-wins/personal-win/update', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@updatePersonalWin');
$router->post('/refocus/progress-wins/personal-win/delete', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@deletePersonalWin');
$router->post('/refocus/progress-wins/favourite', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@setFavourite');
$router->post('/refocus/progress-wins/private-note', \CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class . '@savePrivateNote');

// 27b. Student Preferences (Bilingual UI Language Toggle)
$router->post('/student/preferences/lang', \CNM\Dashboard\App\Controllers\StudentLanguageController::class . '@updateLanguage');

// 27c. Student Settings Hub & End-to-End Preferences
$router->web('/dashboard/settings', 'CNM\\Dashboard\\App\\Controllers\\StudentSettingsController@showSettingsWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->get('/student/settings', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@getSettings');
$router->post('/student/settings', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@updateSettings');
$router->post('/student/settings/password', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@updatePassword');
$router->post('/student/settings/sessions/revoke-others', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@revokeOtherSessions');
$router->post('/student/settings/mentor-share/revoke', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@revokeMentorShare');
$router->post('/student/settings/reset', \CNM\Dashboard\App\Controllers\StudentSettingsController::class . '@resetDefaults');

// 27d. Student Profile & Account Hub
$router->web('/dashboard/profile', 'CNM\\Dashboard\\App\\Controllers\\StudentAccountController@showProfileWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/account', 'CNM\\Dashboard\\App\\Controllers\\StudentAccountController@showProfileWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->get('/student/account', \CNM\Dashboard\App\Controllers\StudentAccountController::class . '@getAccount');
$router->post('/student/account/profile', \CNM\Dashboard\App\Controllers\StudentAccountController::class . '@updateProfile');
$router->post('/student/account/share-code/regenerate', \CNM\Dashboard\App\Controllers\StudentAccountController::class . '@regenerateShareCode');

// 27e. 7-Day Free Trial, Public Plans Showcase & Pro Upgrade Hub
$router->web('/plans', 'CNM\\Dashboard\\App\\Controllers\\StudentTrialController@showPublicPlansWeb');
$router->web('/free-trial', 'CNM\\Dashboard\\App\\Controllers\\StudentTrialController@showPublicPlansWeb');
$router->web('/dashboard/upgrade', 'CNM\\Dashboard\\App\\Controllers\\StudentTrialController@showUpgradeWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->web('/dashboard/upgrade/{program}', 'CNM\\Dashboard\\App\\Controllers\\StudentTrialController@showProgramUpgradeWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class
]);
$router->get('/student/trial/status', \CNM\Dashboard\App\Controllers\StudentTrialController::class . '@getTrialStatusRest');
$router->post('/student/trial/start', \CNM\Dashboard\App\Controllers\StudentTrialController::class . '@startTrialRest');

// 28. Programme Modular Routes (Isolated per Builder Swarm Agent)
$cnmRoutesDir = __DIR__;
if (file_exists($cnmRoutesDir . '/reconnect-authoring.php')) {
    require_once $cnmRoutesDir . '/reconnect-authoring.php';
}
if (file_exists($cnmRoutesDir . '/reinforce.php')) {
    require_once $cnmRoutesDir . '/reinforce.php';
}
if (file_exists($cnmRoutesDir . '/rewire.php')) {
    require_once $cnmRoutesDir . '/rewire.php';
}
if (file_exists($cnmRoutesDir . '/rise.php')) {
    require_once $cnmRoutesDir . '/rise.php';
}
if (file_exists($cnmRoutesDir . '/arena.php')) {
    require_once $cnmRoutesDir . '/arena.php';
}




