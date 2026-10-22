<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * Course Admin REST Controller
 *
 * Provides curriculum management for administrators to create, update, and manage
 * courses, sections, and lessons, mapping them to CNM product entitlements.
 */
class CourseAdminController {
    protected CourseRepository $courseRepo;
    protected AuthorizationService $auth;
    protected ?View $view;
    protected ?AssetManager $assets;
    protected ?LectureProgressRepository $progressRepo;

    public function __construct(
        CourseRepository $courseRepo,
        AuthorizationService $auth,
        ?View $view = null,
        ?AssetManager $assets = null,
        ?LectureProgressRepository $progressRepo = null
    ) {
        $this->courseRepo   = $courseRepo;
        $this->auth         = $auth;
        $this->view         = $view;
        $this->assets       = $assets;
        $this->progressRepo = $progressRepo;
    }

    /**
     * Check if the authenticated caller has administrative rights.
     */
    protected function authorizeAdmin(): bool {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return false;
        }

        return user_can($userId, 'manage_options')
            || current_user_can('manage_options')
            || $this->auth->hasRole('administrator');
    }

    /**
     * Extract parameters safely from request.
     */
    protected function extractParams(WP_REST_Request $request): array {
        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }
        return array_merge($params, $request->get_query_params(), $request->get_url_params());
    }

    public function createCourse(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);

        try {
            $courseId = $this->courseRepo->createCourse($params);
            return new WP_REST_Response([
                'success'   => true,
                'course_id' => $courseId,
                'message'   => 'Course created successfully.',
            ], 201);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to create course.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function updateCourse(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $courseId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($courseId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid course ID.'], 400);
        }

        try {
            $updated = $this->courseRepo->updateCourse($courseId, $params);
            if (!$updated) {
                return new WP_REST_Response(['error' => 'Course not found or no changes made.'], 404);
            }

            return new WP_REST_Response([
                'success'   => true,
                'course_id' => $courseId,
                'message'   => 'Course updated successfully.',
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to update course.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function deleteCourse(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $courseId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($courseId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid course ID.'], 400);
        }

        $deleted = $this->courseRepo->deleteCourse($courseId);
        return new WP_REST_Response([
            'success'   => $deleted,
            'course_id' => $courseId,
        ], $deleted ? 200 : 404);
    }

    public function createSection(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        if (empty($params['course_id']) && $request->get_param('id')) {
            $params['course_id'] = (int) $request->get_param('id');
        }

        try {
            $sectionId = $this->courseRepo->createSection($params);
            return new WP_REST_Response([
                'success'    => true,
                'section_id' => $sectionId,
                'message'    => 'Section created successfully.',
            ], 201);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to create section.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function updateSection(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $sectionId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($sectionId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid section ID.'], 400);
        }

        try {
            $updated = $this->courseRepo->updateSection($sectionId, $params);
            return new WP_REST_Response([
                'success'    => $updated,
                'section_id' => $sectionId,
            ], $updated ? 200 : 404);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to update section.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function deleteSection(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $sectionId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($sectionId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid section ID.'], 400);
        }

        $deleted = $this->courseRepo->deleteSection($sectionId);
        return new WP_REST_Response([
            'success'    => $deleted,
            'section_id' => $sectionId,
        ], $deleted ? 200 : 404);
    }

    public function createLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        if (empty($params['course_id']) && $request->get_param('id')) {
            $params['course_id'] = (int) $request->get_param('id');
        }

        try {
            $lessonId = $this->courseRepo->createLesson($params);
            return new WP_REST_Response([
                'success'   => true,
                'lesson_id' => $lessonId,
                'message'   => 'Lesson created successfully.',
            ], 201);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to create lesson.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function updateLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        try {
            $updated = $this->courseRepo->updateLesson($lessonId, $params);
            return new WP_REST_Response([
                'success'   => $updated,
                'lesson_id' => $lessonId,
            ], $updated ? 200 : 404);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to update lesson.',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function deleteLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $deleted = $this->courseRepo->deleteLesson($lessonId);
        return new WP_REST_Response([
            'success'   => $deleted,
            'lesson_id' => $lessonId,
        ], $deleted ? 200 : 404);
    }

    public function listAll(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $courses = $this->courseRepo->getAllCoursesForAdmin();
        return new WP_REST_Response([
            'success' => true,
            'courses' => $courses,
        ], 200);
    }

    public function getCourseTree(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $courseId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($courseId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid course ID.'], 400);
        }

        $tree = $this->courseRepo->getCourseTreeForAdmin($courseId);
        if (!$tree) {
            return new WP_REST_Response(['error' => 'Course not found.'], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'course'  => $tree,
        ], 200);
    }

    /**
     * Inspect any student's course and lecture progress (Admin Only).
     */
    public function getStudentProgress(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $studentId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid student ID.'], 400);
        }

        if (!$this->progressRepo) {
            $this->progressRepo = function_exists('cnm_app') ? cnm_app(LectureProgressRepository::class) : null;
        }

        $summary = $this->progressRepo ? $this->progressRepo->getStudentSummary($studentId) : [];
        $courses = $this->courseRepo->getAccessibleCourses($studentId);

        return new WP_REST_Response([
            'success'    => true,
            'student_id' => $studentId,
            'summary'    => $summary,
            'courses'    => $courses,
        ], 200);
    }

    /**
     * Show Curriculum Management Web Page.
     */
    public function showCurriculumAdminWeb(array $params = []): void {
        if (!$this->authorizeAdmin()) {
            wp_die('Access denied: Administrator privileges required.', 'Access Denied', ['response' => 403]);
        }

        if (!$this->view) {
            $this->view = function_exists('cnm_app') ? cnm_app(View::class) : null;
        }
        if (!$this->assets) {
            $this->assets = function_exists('cnm_app') ? cnm_app(AssetManager::class) : null;
        }
        if (!$this->progressRepo) {
            $this->progressRepo = function_exists('cnm_app') ? cnm_app(LectureProgressRepository::class) : null;
        }

        $allCourses = $this->courseRepo->getAllCoursesForAdmin();

        // Get list of students for progress inspector
        $students = get_users(['role' => 'student', 'number' => 50, 'orderby' => 'display_name']);

        echo $this->view->render('admin/curriculum-manager', [
            'title'       => 'Curriculum & Course Management - CNM Admin',
            'courses'     => $allCourses,
            'students'    => $students,
            'app_css_url' => $this->assets ? $this->assets->getStyleUrl('css/app.css') : '',
            'app_js_url'  => $this->assets ? $this->assets->getScriptUrl('js/app.js') : '',
            'version'     => function_exists('cnm_config') ? cnm_config('app.version', '1.0.0') : '1.0.0',
        ], 'layouts/dashboard');
    }
}
