<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Admin\CourseAdminOperationsService;
use CNM\Dashboard\Services\Batch\BatchManagementService;
use CNM\Dashboard\Services\Curriculum\ContentWorkflowService;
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
    protected ?\CNM\Dashboard\Database\CheckpointRepository $checkpointRepo;
    protected CourseAdminOperationsService $opsService;
    protected static bool $routesRegistered = false;

    public function __construct(
        CourseRepository $courseRepo,
        AuthorizationService $auth,
        ?View $view = null,
        ?AssetManager $assets = null,
        ?LectureProgressRepository $progressRepo = null,
        ?\CNM\Dashboard\Database\CheckpointRepository $checkpointRepo = null,
        ?CourseAdminOperationsService $opsService = null
    ) {
        $this->courseRepo     = $courseRepo;
        $this->auth           = $auth;
        $this->view           = $view;
        $this->assets         = $assets;
        $this->progressRepo   = $progressRepo;
        $this->checkpointRepo = $checkpointRepo ?? \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\CheckpointRepository::class);
        $this->opsService     = $opsService ?? new CourseAdminOperationsService();
        $this->registerRoutes();
    }

    /**
     * Register direct chapter provisioning and Udemy-style chapter quick-content REST endpoints.
     */
    public function registerRoutes(): void {
        if (self::$routesRegistered) {
            return;
        }
        self::$routesRegistered = true;

        $registerFn = function (): void {
            if (!function_exists('register_rest_route')) {
                return;
            }
            $namespace = 'cnm-dashboard/v1';

            register_rest_route($namespace, '/courses/admin/provision-canonical-chapters', [
                'methods'             => 'POST',
                'callback'            => [$this, 'provisionCanonicalChapters'],
                'permission_callback' => [$this, 'checkAdminRestPermission'],
            ]);

            register_rest_route($namespace, '/courses/admin/sections/(?P<id>\d+)/quick-content', [
                'methods'             => 'POST',
                'callback'            => [$this, 'saveSectionQuickContent'],
                'permission_callback' => [$this, 'checkAdminRestPermission'],
            ]);
        };

        if (function_exists('did_action') && did_action('rest_api_init')) {
            $registerFn();
        }
        if (function_exists('add_action')) {
            add_action('rest_api_init', $registerFn);
        }
    }

    /**
     * REST permission callback enforcing logged-in administrator access.
     */
    public function checkAdminRestPermission(WP_REST_Request $request): bool {
        return $this->authorizeAdmin();
    }

    /**
     * Verify optional CSRF nonce when provided on REST requests.
     */
    protected function verifyRestCsrfIfPresent(WP_REST_Request $request): ?WP_REST_Response {
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');

        if (!empty($nonce) && function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }
        return null;
    }

    /**
     * Check if the authenticated caller has administrative or curriculum editor rights.
     */
    protected function authorizeAdmin(): bool {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return false;
        }

        if (method_exists(AuthorizationService::class, 'canManageCurriculum')) {
            return AuthorizationService::canManageCurriculum();
        }

        return user_can($userId, 'manage_options')
            || current_user_can('manage_options')
            || user_can($userId, 'manage_cnm_curriculum')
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

        $overview = $this->opsService->buildCurriculumOverviewData($this->courseRepo);

        echo $this->view->render('admin/curriculum-manager', [
            'title'            => 'Curriculum & Course Management - CNM Admin',
            'courses'          => $overview['courses'],
            'students'         => $overview['students'],
            'taxonomy'         => $overview['taxonomy'],
            'publishedLessons' => $overview['publishedLessons'],
            'curriculumStats'  => $overview['curriculumStats'],
            'uploadLimits'     => $this->buildUploadLimitsMetadata(),
            'app_css_url'      => $this->assets ? $this->assets->getStyleUrl('css/app.css') : '',
            'app_js_url'       => $this->assets ? $this->assets->getScriptUrl('js/app.js') : '',
            'version'          => function_exists('cnm_config') ? cnm_config('app.version', '1.0.0') : '1.0.0',
        ], 'layouts/dashboard');
    }

    /**
     * Get all academic taxonomy entities for admin UI dropdowns.
     */
    public function getAcademicTaxonomy(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        return new WP_REST_Response([
            'success'  => true,
            'taxonomy' => $this->courseRepo->getAllAcademicTaxonomy(),
        ], 200);
    }

    /**
     * Author or update canonical chapter subtopics for curriculum management.
     */
    public function upsertChapterSubtopics(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $subjectId = (int) ($params['subject_id'] ?? 0);
        $chapterKey = sanitize_text_field((string) ($params['chapter_key'] ?? ''));
        $topicName = sanitize_text_field((string) ($params['topic_name'] ?? ''));
        $subtopics = is_array($params['subtopics'] ?? null) ? $params['subtopics'] : [];
        $classLevel = !empty($params['class_level']) ? sanitize_text_field((string) $params['class_level']) : null;
        $examScope = !empty($params['exam_scope']) ? sanitize_text_field((string) $params['exam_scope']) : null;
        $isFixture = !empty($params['is_test_fixture']);

        try {
            $authored = $this->courseRepo->upsertChapterSubtopics(
                $subjectId,
                $chapterKey,
                $topicName,
                $subtopics,
                $classLevel,
                $examScope,
                $isFixture
            );
            return new WP_REST_Response([
                'success' => true,
                'chapter' => $authored,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'error'   => 'server_error',
                'message' => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * Get published lessons across courses for cross-program link dropdown.
     */
    public function getPublishedLessons(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $exclude = $request->get_param('exclude_product');
        return new WP_REST_Response([
            'success' => true,
            'lessons' => $this->courseRepo->getAllPublishedLessonsForSelect($exclude ? (string) $exclude : null),
        ], 200);
    }

    /**
     * Upload protected PDF resource for a lesson.
     */
    public function uploadLessonResource(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $files = $request->get_file_params();
        if (empty($files['resource_file'])) {
            $files = $_FILES;
        }

        if (empty($files['resource_file']) || !isset($files['resource_file']['error']) || $files['resource_file']['error'] !== UPLOAD_ERR_OK) {
            return new WP_REST_Response(['error' => 'No valid resource file uploaded or upload error occurred.'], 400);
        }

        $res = $this->opsService->uploadLessonResourceFile($this->courseRepo, $lessonId, $files['resource_file'], $params);
        return new WP_REST_Response($res['body'], $res['status']);
    }

    /**
     * Delete protected PDF resource attached to a lesson.
     * Never reports success when the operation fails.
     */
    public function deleteLessonResource(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (empty($meta['resource_filename'])) {
            return new WP_REST_Response(['error' => 'No attached resource found for lesson.'], 404);
        }

        $deleted = $this->courseRepo->deleteLessonResource($lessonId);
        if (!$deleted) {
            return new WP_REST_Response([
                'error'   => 'resource_deletion_failed',
                'message' => 'Failed to delete protected resource file or metadata.',
                'success' => false,
            ], 500);
        }

        return new WP_REST_Response([
            'success'   => true,
            'lesson_id' => $lessonId,
            'message'   => 'Protected resource deleted successfully.',
        ], 200);
    }

    /**
     * Get checkpoint for a lesson (Admin view with answer keys and explanations).
     */
    public function getLessonCheckpoint(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Unauthorized admin access.'], 403);
        }

        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId, false);
        return new WP_REST_Response([
            'success'    => true,
            'lesson_id'  => $lessonId,
            'checkpoint' => $checkpoint,
        ], 200);
    }

    /**
     * Create or update checkpoint and questions for a lesson.
     */
    public function saveLessonCheckpoint(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Unauthorized admin access.'], 403);
        }

        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $params = $this->extractParams($request);
        try {
            $checkpoint = $this->checkpointRepo->createOrUpdateCheckpoint($lessonId, $params, get_current_user_id());
            return new WP_REST_Response([
                'success'    => true,
                'message'    => 'Checkpoint saved successfully.',
                'checkpoint' => $checkpoint,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response([
                'error'   => 'validation_error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'error'   => 'server_error',
                'message' => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * Publish checkpoint after validation.
     */
    public function publishCheckpoint(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Unauthorized admin access.'], 403);
        }

        $checkpointId = (int) $request->get_param('id');
        if ($checkpointId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid checkpoint ID.'], 400);
        }

        try {
            $checkpoint = $this->checkpointRepo->publishCheckpoint($checkpointId);
            return new WP_REST_Response([
                'success'    => true,
                'message'    => 'Checkpoint published successfully.',
                'checkpoint' => $checkpoint,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response([
                'error'   => 'validation_error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'error'   => 'server_error',
                'message' => 'An unexpected server error occurred. Please try again.',
            ]);
        }
    }

    /**
     * Unpublish checkpoint to draft.
     */
    public function unpublishCheckpoint(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Unauthorized admin access.'], 403);
        }

        $checkpointId = (int) $request->get_param('id');
        if ($checkpointId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid checkpoint ID.'], 400);
        }

        $checkpoint = $this->checkpointRepo->unpublishCheckpoint($checkpointId);
        return new WP_REST_Response([
            'success'    => true,
            'message'    => 'Checkpoint unpublished to draft.',
            'checkpoint' => $checkpoint,
        ], 200);
    }

    /* -------------------------------------------------------------------------
     * RECONNECT v1 Admin Media, Supplements & Publication Endpoints
     * ---------------------------------------------------------------------- */

    public function buildUploadLimitsMetadata(): array {
        $phpUploadMax = (string) ini_get('upload_max_filesize');
        $phpPostMax   = (string) ini_get('post_max_size');
        $phpMaxExec   = (int) ini_get('max_execution_time');

        return [
            'php_upload_max_filesize'    => $phpUploadMax ?: '300M',
            'php_post_max_size'          => $phpPostMax ?: '1000M',
            'php_max_execution_time_sec' => $phpMaxExec,
            'nginx_client_max_body_size' => '1000M',
            'max_video_mb'               => 300,
            'max_pdf_mb'                 => 25,
            'max_visual_mb'              => 10,
            'max_captions_mb'            => 5,
            'supported_formats'          => [
                'video'    => ['.mp4 (H.264/AAC MP4)'],
                'captions' => ['.vtt (WebVTT)'],
                'visuals'  => ['.svg', '.png', '.jpg', '.jpeg', '.webp'],
                'pdf'      => ['.pdf (application/pdf)'],
            ],
        ];
    }

    public function getUploadLimits(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        return new WP_REST_Response([
            'success' => true,
            'limits'  => $this->buildUploadLimitsMetadata(),
        ], 200);
    }

    /**
     * Explicitly publish a lesson after enforcing all RECONNECT publication requirements.
     */
    public function publishLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $validation = $this->courseRepo->validateLessonForPublication($lessonId, true, $params);
        if (!$validation['valid']) {
            return new WP_REST_Response([
                'error'             => 'publication_requirements_not_met',
                'message'           => implode(' ', $validation['errors']),
                'validation_errors' => $validation['errors'],
                'taxonomy_status'   => $validation['taxonomy_status'],
                'media_exists'      => $validation['media_exists'],
            ], 400);
        }

        try {
            $updated = $this->courseRepo->updateLesson($lessonId, array_merge($params, [
                'status'                           => 'published',
                'enforce_publication_requirements' => true,
            ]));
            try {
                (new ContentWorkflowService(null, $this->courseRepo))
                    ->captureSnapshot('lesson', $lessonId, 'published', (int) get_current_user_id(), 'Published via CourseAdminController');
            } catch (\Throwable $we) {
                error_log('CNM content snapshot notice: ' . $we->getMessage());
            }
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'lesson_published', ['lesson_id' => $lessonId, 'actor_id' => (int) get_current_user_id()]);
            }
            return new WP_REST_Response([
                'success'   => $updated,
                'lesson_id' => $lessonId,
                'status'    => 'published',
                'message'   => 'Lesson published successfully.',
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'publication_failed',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Explicitly unpublish a lesson back to draft.
     */
    public function unpublishLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $updated = $this->courseRepo->updateLesson($lessonId, ['status' => 'draft']);
        try {
            (new ContentWorkflowService(null, $this->courseRepo))
                ->captureSnapshot('lesson', $lessonId, 'draft', (int) get_current_user_id(), 'Unpublished to draft');
        } catch (\Throwable $we) {
            error_log('CNM content snapshot notice: ' . $we->getMessage());
        }
        return new WP_REST_Response([
            'success'   => $updated,
            'lesson_id' => $lessonId,
            'status'    => 'draft',
            'message'   => 'Lesson unpublished to draft.',
        ], 200);
    }

    /**
     * Upload a lecture video (.mp4) for a lesson into protected_resources/videos/.
     */
    public function uploadLessonMedia(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $files = $request->get_file_params();
        if (empty($files['video_file'])) {
            $files = $_FILES;
        }

        if (empty($files['video_file']) || !isset($files['video_file']['error'])) {
            return new WP_REST_Response([
                'error'   => 'missing_video_file',
                'message' => 'No lecture video file uploaded.',
            ], 400);
        }

        $uploaded = $files['video_file'];
        if ((int) $uploaded['error'] !== UPLOAD_ERR_OK) {
            return new WP_REST_Response([
                'error'   => 'upload_error',
                'message' => 'Upload failed with PHP code ' . (int) $uploaded['error'] . '. Max single upload is ' . ini_get('upload_max_filesize') . '.',
            ], 400);
        }

        $res = $this->opsService->uploadLessonVideoFile($this->courseRepo, $lesson, $uploaded, $params);
        return new WP_REST_Response($res['body'], $res['status']);
    }

    /**
     * Upload WebVTT captions (.vtt) for a lesson.
     */
    public function uploadLessonCaptions(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $files = $request->get_file_params();
        if (empty($files['captions_file'])) {
            $files = $_FILES;
        }

        if (empty($files['captions_file']) || !isset($files['captions_file']['error']) || (int) $files['captions_file']['error'] !== UPLOAD_ERR_OK) {
            return new WP_REST_Response([
                'error'   => 'missing_captions_file',
                'message' => 'No valid WebVTT (.vtt) file uploaded.',
            ], 400);
        }

        $res = $this->opsService->uploadLessonCaptionsFile($this->courseRepo, $lessonId, $files['captions_file'], $params);
        return new WP_REST_Response($res['body'], $res['status']);
    }

    public function deleteLessonCaptions(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        $deleted = $this->courseRepo->deleteLessonCaptions($lessonId);
        return new WP_REST_Response([
            'success'   => $deleted,
            'lesson_id' => $lessonId,
        ], $deleted ? 200 : 404);
    }

    /**
     * Upload a concept visual / diagram (.svg, .png, .jpg, .jpeg, .webp) for a lesson.
     */
    public function uploadLessonVisual(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $files = $request->get_file_params();
        if (empty($files['visual_file'])) {
            $files = $_FILES;
        }

        if (empty($files['visual_file']) || !isset($files['visual_file']['error']) || (int) $files['visual_file']['error'] !== UPLOAD_ERR_OK) {
            return new WP_REST_Response([
                'error'   => 'missing_visual_file',
                'message' => 'No valid concept visual file uploaded.',
            ], 400);
        }

        $res = $this->opsService->uploadLessonVisualFile($this->courseRepo, $lessonId, $files['visual_file'], $params);
        return new WP_REST_Response($res['body'], $res['status']);
    }

    public function deleteLessonVisual(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        $visualId = (string) $request->get_param('visualId');
        if ($lessonId <= 0 || trim($visualId) === '') {
            return new WP_REST_Response(['error' => 'Invalid lesson or visual ID.'], 400);
        }
        $deleted = $this->courseRepo->deleteLessonVisual($lessonId, $visualId);
        return new WP_REST_Response([
            'success'   => $deleted,
            'lesson_id' => $lessonId,
            'visual_id' => $visualId,
        ], $deleted ? 200 : 404);
    }

    /**
     * Save Formula Chart for a lesson.
     */
    public function saveLessonFormulaChart(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        try {
            $chart = $this->courseRepo->saveLessonFormulaChart($lessonId, $params);
            return new WP_REST_Response([
                'success'       => true,
                'lesson_id'     => $lessonId,
                'formula_chart' => $chart,
                'message'       => 'Formula chart saved.',
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        }
    }

    public function deleteLessonFormulaChart(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        $deleted = $this->courseRepo->deleteLessonFormulaChart($lessonId);
        return new WP_REST_Response(['success' => $deleted, 'lesson_id' => $lessonId], 200);
    }

    /**
     * Save Handbook sections for a lesson.
     */
    public function saveLessonHandbook(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        try {
            $handbook = $this->courseRepo->saveLessonHandbook($lessonId, $params);
            return new WP_REST_Response([
                'success'   => true,
                'lesson_id' => $lessonId,
                'handbook'  => $handbook,
                'message'   => 'Concept handbook saved.',
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        }
    }

    public function deleteLessonHandbook(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        $deleted = $this->courseRepo->deleteLessonHandbook($lessonId);
        return new WP_REST_Response(['success' => $deleted, 'lesson_id' => $lessonId], 200);
    }

    /**
     * Save timestamped Lesson Outline items for a lesson.
     */
    public function saveLessonOutline(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }
        $outline = isset($params['outline']) && is_array($params['outline']) ? $params['outline'] : [];
        try {
            $saved = $this->courseRepo->saveLessonOutline($lessonId, $outline);
            return new WP_REST_Response([
                'success'        => true,
                'lesson_id'      => $lessonId,
                'lesson_outline' => $saved,
                'message'        => 'Lesson outline saved.',
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/courses/admin/provision-canonical-chapters
     * Idempotently ensures the 4 canonical subject courses and all 116 canonical IIT-JEE & NEET
     * chapters exist as sequenced sections with ready-to-upload primary lesson slots.
     */
    public function provisionCanonicalChapters(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        try {
            $result = \CNM\Dashboard\Services\CanonicalCourseCurriculumProvisioner::ensureProvisioned(null, $this->courseRepo);
            $allCourses = $this->courseRepo->getAllCoursesForAdmin();
            $realCoursesCount = 0;
            $realChaptersCount = 0;
            $realLessonsCount = 0;
            foreach ($allCourses as $c) {
                if (!empty($c['is_fixture_like'])) {
                    continue;
                }
                $realCoursesCount++;
                $realChaptersCount += count($c['sections'] ?? []);
                $realLessonsCount += (int) ($c['total_lessons'] ?? 0);
            }

            $result['course_stats'] = [
                'real_courses_count'  => $realCoursesCount,
                'real_chapters_count' => $realChaptersCount,
                'real_lessons_total'  => $realLessonsCount,
            ];

            return new WP_REST_Response($result, 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'provision_failed',
                'message' => 'Could not provision canonical chapters due to a server error.',
            ]);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/courses/admin/sections/(?P<id>\d+)/quick-content
     * Accepts a Udemy-style chapter content payload for section `id`, auto-resolving or creating
     * the primary chapter lesson slot and saving video, captions, PDF, handbook summary,
     * formula card, MCQ checkpoint question, practice exercise, sequencing, and bookmark/doubt options.
     */
    public function saveSectionQuickContent(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $params = $this->extractParams($request);
        $sectionId = (int) ($params['id'] ?? $params['section_id'] ?? $request->get_param('id'));
        if ($sectionId <= 0) {
            $route = (string) $request->get_route();
            if (preg_match('#/sections/(\d+)/quick-content#', $route, $m)) {
                $sectionId = (int) $m[1];
            }
        }

        if ($sectionId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid section ID.'], 400);
        }

        $section = $this->courseRepo->getSectionById($sectionId);
        if (!$section) {
            return new WP_REST_Response(['error' => 'Chapter section not found.'], 404);
        }

        $courseId = (int) $section->course_id;
        $course = $this->courseRepo->getCourseById($courseId);
        if (!$course) {
            return new WP_REST_Response(['error' => 'Parent course not found.'], 404);
        }

        try {
            $payload = $this->opsService->saveSectionQuickContent(
                $this->courseRepo,
                $this->checkpointRepo,
                $section,
                $course,
                $params,
                (int) get_current_user_id()
            );
            return new WP_REST_Response($payload, 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'success' => false,
                'error'   => 'quick_content_save_failed',
                'message' => 'Could not save chapter content due to a server error.',
            ]);
        }
    }

    /**
     * POST /courses/lessons/{id}/submit-review
     * Transition lesson to `review` state and capture revision snapshot.
     */
    public function submitLessonForReview(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Curriculum editor privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $summary = sanitize_text_field((string) ($params['summary'] ?? 'Submitted for review'));
        try {
            $res = (new ContentWorkflowService(null, $this->courseRepo))
                ->submitLessonForReview($lessonId, (int) get_current_user_id(), $summary);
            return new WP_REST_Response($res, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 404);
        }
    }

    /**
     * POST /courses/lessons/{id}/approve-publish
     * Approve & publish lesson immediately or schedule future publication.
     */
    public function approveAndPublishLesson(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden: Curriculum editor privileges required.'], 403);
        }
        $lessonId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $scheduledAt = !empty($params['scheduled_publish_at']) ? sanitize_text_field((string) $params['scheduled_publish_at']) : null;
        $summary = sanitize_text_field((string) ($params['summary'] ?? ''));

        try {
            $res = (new ContentWorkflowService(null, $this->courseRepo))
                ->approveAndPublishLesson($lessonId, (int) get_current_user_id(), $scheduledAt, $summary);
            if (empty($res['success'])) {
                return new WP_REST_Response($res, 400);
            }
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'lesson_approved', ['lesson_id' => $lessonId, 'scheduled_at' => $scheduledAt, 'actor_id' => (int) get_current_user_id()]);
            }
            return new WP_REST_Response($res, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 404);
        }
    }

    /**
     * POST /courses/admin/publish-scheduled
     */
    public function publishScheduledLessons(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden'], 403);
        }
        $res = (new ContentWorkflowService(null, $this->courseRepo))
            ->publishDueScheduledLessons((int) get_current_user_id());
        return new WP_REST_Response(array_merge(['success' => true], $res), 200);
    }

    /**
     * GET /courses/admin/revisions/{entity_type}/{id}
     */
    public function listEntityRevisions(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden'], 403);
        }
        $entityType = sanitize_key((string) ($request->get_param('entity_type') ?: 'lesson'));
        $entityId = (int) $request->get_param('id');
        $revisions = (new ContentWorkflowService(null, $this->courseRepo))
            ->listRevisions($entityType, $entityId);
        return new WP_REST_Response(['success' => true, 'revisions' => $revisions], 200);
    }

    /**
     * POST /courses/admin/revisions/{revision_id}/rollback
     */
    public function rollbackEntityRevision(WP_REST_Request $request): WP_REST_Response {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['error' => 'Forbidden'], 403);
        }
        $revisionId = (int) $request->get_param('revision_id');
        try {
            $res = (new ContentWorkflowService(null, $this->courseRepo))
                ->rollbackRevision($revisionId, (int) get_current_user_id());
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'content_revision_rollback', ['revision_id' => $revisionId, 'actor_id' => (int) get_current_user_id()]);
            }
            return new WP_REST_Response($res, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 404);
        }
    }
}
