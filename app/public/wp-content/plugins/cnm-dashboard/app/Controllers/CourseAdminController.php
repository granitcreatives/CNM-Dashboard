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
    protected ?\CNM\Dashboard\Database\CheckpointRepository $checkpointRepo;

    public function __construct(
        CourseRepository $courseRepo,
        AuthorizationService $auth,
        ?View $view = null,
        ?AssetManager $assets = null,
        ?LectureProgressRepository $progressRepo = null,
        ?\CNM\Dashboard\Database\CheckpointRepository $checkpointRepo = null
    ) {
        $this->courseRepo     = $courseRepo;
        $this->auth           = $auth;
        $this->view           = $view;
        $this->assets         = $assets;
        $this->progressRepo   = $progressRepo;
        $this->checkpointRepo = $checkpointRepo ?? \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\CheckpointRepository::class);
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
        $taxonomy = $this->courseRepo->getAllAcademicTaxonomy();
        $publishedLessons = $this->courseRepo->getAllPublishedLessonsForSelect();

        // Get list of students for progress inspector
        $students = get_users(['role' => 'student', 'number' => 50, 'orderby' => 'display_name']);

        echo $this->view->render('admin/curriculum-manager', [
            'title'            => 'Curriculum & Course Management - CNM Admin',
            'courses'          => $allCourses,
            'students'         => $students,
            'taxonomy'         => $taxonomy,
            'publishedLessons' => $publishedLessons,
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
            return new WP_REST_Response(['error' => 'server_error', 'message' => $e->getMessage()], 500);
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

        $uploaded = $files['resource_file'];
        $tmpPath = $uploaded['tmp_name'];
        $origName = $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        // Strict extension validation
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return new WP_REST_Response([
                'error'   => 'invalid_file_type',
                'message' => 'Protected resources must be PDF files (.pdf). Received: ' . $ext,
            ], 400);
        }

        // Strict MIME validation
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if ($detectedMime !== 'application/pdf') {
            return new WP_REST_Response([
                'error'   => 'invalid_mime_type',
                'message' => 'Detected MIME type is not application/pdf. Received: ' . $detectedMime,
            ], 400);
        }

        // 25MB max size limit
        if ($fileSize > 25 * 1024 * 1024) {
            return new WP_REST_Response(['error' => 'File size exceeds maximum allowed limit (25MB).'], 400);
        }

        $storageDir = defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH)) . '/protected_resources'
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_resources';

        if (!file_exists($storageDir)) {
            wp_mkdir_p($storageDir);
            file_put_contents($storageDir . '/.htaccess', "Deny from all\n");
            file_put_contents($storageDir . '/index.php', "<?php // Silence is golden.\n");
        }

        $existingMeta = $this->courseRepo->getLessonMeta($lessonId);
        $oldFilename = !empty($existingMeta['resource_filename']) ? $existingMeta['resource_filename'] : null;

        $sanitizedBase = sanitize_file_name(pathinfo($origName, PATHINFO_FILENAME));
        $uniqueFilename = sprintf('res_%d_%s_%s.pdf', $lessonId, bin2hex(random_bytes(8)), $sanitizedBase);
        $targetPath = $storageDir . '/' . $uniqueFilename;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            if (!copy($tmpPath, $targetPath)) {
                return new WP_REST_Response(['error' => 'Failed to store protected PDF.'], 500);
            }
        }

        $resourceTitle = !empty($params['resource_title'])
            ? sanitize_text_field($params['resource_title'])
            : pathinfo($origName, PATHINFO_FILENAME);

        $attached = false;
        try {
            $attached = $this->courseRepo->attachLessonResource($lessonId, [
                'title'         => $resourceTitle,
                'filename'      => $uniqueFilename,
                'original_name' => $origName,
                'filesize'      => $fileSize,
            ]);
        } catch (\Throwable $e) {
            $attached = false;
        }

        if (!$attached) {
            // Attachment failure: remove the newly uploaded orphan file immediately
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return new WP_REST_Response([
                'error'   => 'resource_attachment_failed',
                'message' => 'Failed to persist resource metadata. Uploaded file was removed from storage.',
            ], 500);
        }

        // On replacement, preserve old resource until new attachment succeeds, then remove superseded file
        if ($oldFilename && $oldFilename !== $uniqueFilename) {
            $oldFullPath = $storageDir . '/' . basename($oldFilename);
            if (file_exists($oldFullPath)) {
                $removed = @unlink($oldFullPath);
                if (!$removed && file_exists($oldFullPath)) {
                    return new WP_REST_Response([
                        'success'         => true,
                        'message'         => 'New PDF attached, but removing superseded file failed.',
                        'warning'         => 'superseded_file_cleanup_failed',
                        'superseded_file' => $oldFilename,
                        'resource'        => [
                            'title'         => $resourceTitle,
                            'filename'      => $uniqueFilename,
                            'original_name' => $origName,
                            'filesize'      => $fileSize,
                            'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/resource'),
                        ],
                    ], 200);
                }
            }
        }

        return new WP_REST_Response([
            'success'  => true,
            'message'  => 'Protected PDF uploaded successfully.',
            'resource' => [
                'title'         => $resourceTitle,
                'filename'      => $uniqueFilename,
                'original_name' => $origName,
                'filesize'      => $fileSize,
                'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/resource'),
            ],
        ], 201);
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
            return new WP_REST_Response([
                'error'   => 'server_error',
                'message' => $e->getMessage(),
            ], 500);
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
            return new WP_REST_Response([
                'error'   => 'server_error',
                'message' => $e->getMessage(),
            ], 500);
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
}
