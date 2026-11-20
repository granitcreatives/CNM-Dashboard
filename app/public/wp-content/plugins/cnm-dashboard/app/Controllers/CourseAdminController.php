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
        $students = get_users([
            'role'    => 'student',
            'number'  => 250,
            'orderby' => 'display_name',
            'fields'  => ['ID', 'display_name', 'user_email'],
        ]);

        $curriculumStats = [
            'real_courses_count'       => 0,
            'fixture_courses_count'    => 0,
            'real_published_courses'   => 0,
            'real_draft_courses'       => 0,
            'real_chapters_count'      => 0,
            'real_lessons_total'       => 0,
            'real_lessons_published'   => 0,
            'real_video_pending'       => 0,
            'real_mapping_pending'     => 0,
            'real_unsectioned_lessons' => 0,
            'subject_counts'           => [
                'Physics'     => 0,
                'Chemistry'   => 0,
                'Mathematics' => 0,
                'Biology'     => 0,
                'Unmapped'    => 0,
            ],
            'program_real_counts'      => [],
            'program_all_counts'       => [],
        ];

        foreach ($allCourses as $c) {
            $isFixture = !empty($c['is_fixture_like']);
            $product = strtolower(trim((string) ($c['product_code'] ?? 'reconnect')));

            if (!isset($curriculumStats['program_all_counts'][$product])) {
                $curriculumStats['program_all_counts'][$product] = 0;
            }
            $curriculumStats['program_all_counts'][$product]++;

            if ($isFixture) {
                $curriculumStats['fixture_courses_count']++;
                continue;
            }

            // Real course
            $curriculumStats['real_courses_count']++;
            if (!isset($curriculumStats['program_real_counts'][$product])) {
                $curriculumStats['program_real_counts'][$product] = 0;
            }
            $curriculumStats['program_real_counts'][$product]++;

            $isPublished = (strtolower(trim((string) ($c['status'] ?? 'draft'))) === 'published');
            if ($isPublished) {
                $curriculumStats['real_published_courses']++;
            } else {
                $curriculumStats['real_draft_courses']++;
            }

            $curriculumStats['real_chapters_count'] += count($c['sections'] ?? []);
            $curriculumStats['real_unsectioned_lessons'] += count($c['unsectioned_lessons'] ?? []);
            $curriculumStats['real_video_pending'] += (int) ($c['video_pending_count'] ?? 0);
            $curriculumStats['real_mapping_pending'] += (int) ($c['mapping_pending_lessons_count'] ?? 0);

            $cLessons = (int) ($c['total_lessons'] ?? 0);
            $cPubLessons = (int) ($c['published_lessons'] ?? 0);
            $curriculumStats['real_lessons_total'] += $cLessons;
            $curriculumStats['real_lessons_published'] += $cPubLessons;

            $rawSubj = trim((string) ($c['subject_name'] ?? ''));
            $normSubj = 'Unmapped';
            if (strcasecmp($rawSubj, 'Physics') === 0) {
                $normSubj = 'Physics';
            } elseif (strcasecmp($rawSubj, 'Chemistry') === 0) {
                $normSubj = 'Chemistry';
            } elseif (strcasecmp($rawSubj, 'Mathematics') === 0 || strcasecmp($rawSubj, 'Math') === 0 || strcasecmp($rawSubj, 'Maths') === 0) {
                $normSubj = 'Mathematics';
            } elseif (strcasecmp($rawSubj, 'Biology') === 0) {
                $normSubj = 'Biology';
            }
            $curriculumStats['subject_counts'][$normSubj]++;
        }

        echo $this->view->render('admin/curriculum-manager', [
            'title'            => 'Curriculum & Course Management - CNM Admin',
            'courses'          => $allCourses,
            'students'         => $students,
            'taxonomy'         => $taxonomy,
            'publishedLessons' => $publishedLessons,
            'curriculumStats'  => $curriculumStats,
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

        $tmpPath  = (string) $uploaded['tmp_name'];
        $origName = (string) ($params['original_name'] ?? $uploaded['name']);
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'mp4') {
            return new WP_REST_Response([
                'error'   => 'invalid_file_type',
                'message' => 'Lecture videos must be MP4 (.mp4) files. Received: .' . $ext,
            ], 400);
        }

        if ($fileSize <= 0 || $fileSize > 300 * 1024 * 1024) {
            return new WP_REST_Response([
                'error'   => 'invalid_file_size',
                'message' => 'Video file size must be between 1 byte and 300MB.',
            ], 400);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = (string) finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        $headerBytes = @file_get_contents($tmpPath, false, null, 0, 32);
        $hasFtypBox = ($headerBytes !== false && strpos($headerBytes, 'ftyp') !== false);
        if (!in_array($detectedMime, ['video/mp4', 'application/mp4', 'application/octet-stream'], true) || !$hasFtypBox) {
            return new WP_REST_Response([
                'error'   => 'invalid_mime_type',
                'message' => 'Uploaded file is not a valid MP4 container (missing ISO ftyp box or invalid MIME: ' . $detectedMime . ').',
            ], 400);
        }

        $videosDir = $this->courseRepo->getProtectedResourcesBaseDir() . '/videos';
        if (!file_exists($videosDir)) {
            wp_mkdir_p($videosDir);
            file_put_contents($videosDir . '/.htaccess', "Deny from all\n");
            file_put_contents($videosDir . '/index.php', "<?php // Silence is golden.\n");
        }

        $sanitizedBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        if ($sanitizedBase === '') {
            $sanitizedBase = 'lecture';
        }
        $mediaReference = sprintf('lecture_%d_%s_%s', $lessonId, substr(bin2hex(random_bytes(4)), 0, 8), substr($sanitizedBase, 0, 40));
        $uniqueFilename = $mediaReference . '.mp4';
        $targetPath     = $videosDir . '/' . $uniqueFilename;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            if (!@copy($tmpPath, $targetPath)) {
                return new WP_REST_Response([
                    'error'   => 'storage_write_failed',
                    'message' => 'Failed to write lecture video to protected storage.',
                ], 500);
            }
        }

        $durationSeconds = isset($params['duration_seconds']) ? max(0, (int) $params['duration_seconds']) : (int) $lesson->duration_seconds;
        $attached = $this->courseRepo->attachLessonVideo($lessonId, [
            'media_reference'  => $mediaReference,
            'filename'         => $uniqueFilename,
            'original_name'    => $origName,
            'filesize'         => (int) filesize($targetPath),
            'duration_seconds' => $durationSeconds,
        ]);

        if (!$attached) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return new WP_REST_Response([
                'error'   => 'video_attachment_failed',
                'message' => 'Failed to persist lecture video metadata.',
            ], 500);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Lecture video uploaded and verified for protected Range streaming.',
            'video'   => [
                'lesson_id'         => $lessonId,
                'media_reference'   => $mediaReference,
                'filename'          => $uniqueFilename,
                'original_name'     => $origName,
                'filesize'          => (int) filesize($targetPath),
                'duration_seconds'  => $durationSeconds > 0 ? $durationSeconds : (int) $lesson->duration_seconds,
                'processing_status' => 'ready',
            ],
        ], 201);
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

        $uploaded = $files['captions_file'];
        $tmpPath  = (string) $uploaded['tmp_name'];
        $origName = (string) $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'vtt') {
            return new WP_REST_Response([
                'error'   => 'invalid_file_type',
                'message' => 'Captions must be WebVTT (.vtt) files. Received: .' . $ext,
            ], 400);
        }

        if ($fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
            return new WP_REST_Response([
                'error'   => 'invalid_file_size',
                'message' => 'Captions file must be under 5MB.',
            ], 400);
        }

        $contentSample = (string) @file_get_contents($tmpPath, false, null, 0, 64);
        $cleanSample = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($contentSample));
        if ( stripos((string) $cleanSample, 'WEBVTT') !== 0 ) {
            return new WP_REST_Response([
                'error'   => 'invalid_vtt_header',
                'message' => 'Captions file must begin with a valid WEBVTT header.',
            ], 400);
        }

        $captionsDir = $this->courseRepo->getProtectedResourcesBaseDir() . '/captions';
        if (!file_exists($captionsDir)) {
            wp_mkdir_p($captionsDir);
            file_put_contents($captionsDir . '/.htaccess', "Deny from all\n");
            file_put_contents($captionsDir . '/index.php', "<?php // Silence is golden.\n");
        }

        $uniqueFilename = sprintf('cap_%d_%s.vtt', $lessonId, substr(bin2hex(random_bytes(6)), 0, 12));
        $targetPath     = $captionsDir . '/' . $uniqueFilename;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            if (!@copy($tmpPath, $targetPath)) {
                return new WP_REST_Response(['error' => 'Failed to store captions file.'], 500);
            }
        }

        $label   = !empty($params['label']) ? sanitize_text_field((string) $params['label']) : 'English';
        $srclang = !empty($params['srclang']) ? sanitize_text_field((string) $params['srclang']) : 'en';

        $attached = $this->courseRepo->attachLessonCaptions($lessonId, [
            'filename'      => $uniqueFilename,
            'original_name' => $origName,
            'filesize'      => $fileSize,
            'label'         => $label,
            'srclang'       => $srclang,
        ]);

        if (!$attached) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return new WP_REST_Response(['error' => 'Failed to save captions metadata.'], 500);
        }

        return new WP_REST_Response([
            'success'  => true,
            'message'  => 'WebVTT captions attached successfully.',
            'captions' => [
                'filename'      => $uniqueFilename,
                'original_name' => $origName,
                'filesize'      => $fileSize,
                'label'         => $label,
                'srclang'       => $srclang,
                'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/captions.vtt'),
            ],
        ], 201);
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

        $uploaded = $files['visual_file'];
        $tmpPath  = (string) $uploaded['tmp_name'];
        $origName = (string) $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = [
            'svg'  => ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'],
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
        ];

        if (!isset($allowedExts[$ext])) {
            return new WP_REST_Response([
                'error'   => 'invalid_file_type',
                'message' => 'Concept visuals must be SVG, PNG, JPG, or WebP. Received: .' . $ext,
            ], 400);
        }

        if ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
            return new WP_REST_Response([
                'error'   => 'invalid_file_size',
                'message' => 'Concept visual file must be under 10MB.',
            ], 400);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = (string) finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!in_array($detectedMime, $allowedExts[$ext], true)) {
            return new WP_REST_Response([
                'error'   => 'invalid_mime_type',
                'message' => 'Detected MIME type (' . $detectedMime . ') does not match .' . $ext . '.',
            ], 400);
        }

        $canonicalMime = ($ext === 'svg') ? 'image/svg+xml' : $detectedMime;
        $sanitizedSvg = null;
        if ($ext === 'svg') {
            $svgRaw = (string) @file_get_contents($tmpPath);
            $sanitizedSvg = $this->courseRepo->sanitizeAndValidateSvg($svgRaw);
            if ($sanitizedSvg === null) {
                return new WP_REST_Response([
                    'error'   => 'invalid_svg_content',
                    'message' => 'SVG file must contain a valid <svg> element and must not contain executable scripts, event handlers, or external references.',
                ], 400);
            }
        }

        $visualsDir = $this->courseRepo->getProtectedResourcesBaseDir() . '/visuals';
        if (!file_exists($visualsDir)) {
            wp_mkdir_p($visualsDir);
            file_put_contents($visualsDir . '/.htaccess', "Deny from all\n");
            file_put_contents($visualsDir . '/index.php', "<?php // Silence is golden.\n");
        }

        $visualId       = 'vis_' . substr(bin2hex(random_bytes(5)), 0, 10);
        $uniqueFilename = sprintf('vis_%d_%s.%s', $lessonId, $visualId, $ext);
        $targetPath     = $visualsDir . '/' . $uniqueFilename;

        if ($ext === 'svg' && $sanitizedSvg !== null) {
            if (@file_put_contents($targetPath, $sanitizedSvg) === false) {
                return new WP_REST_Response(['error' => 'Failed to store concept visual file.'], 500);
            }
        } elseif (!move_uploaded_file($tmpPath, $targetPath)) {
            if (!@copy($tmpPath, $targetPath)) {
                return new WP_REST_Response(['error' => 'Failed to store concept visual file.'], 500);
            }
        }

        $labels = [];
        if (!empty($params['labels'])) {
            if (is_string($params['labels'])) {
                $decoded = json_decode($params['labels'], true);
                if (is_array($decoded)) {
                    $labels = $decoded;
                }
            } elseif (is_array($params['labels'])) {
                $labels = $params['labels'];
            }
        }

        $entry = $this->courseRepo->addLessonVisual($lessonId, [
            'id'            => $visualId,
            'title'         => $params['title'] ?? pathinfo($origName, PATHINFO_FILENAME),
            'caption'       => $params['caption'] ?? '',
            'alt_text'      => $params['alt_text'] ?? ($params['title'] ?? pathinfo($origName, PATHINFO_FILENAME)),
            'labels'        => $labels,
            'filename'      => $uniqueFilename,
            'original_name' => $origName,
            'filesize'      => $fileSize,
            'mime'          => $canonicalMime,
        ]);

        $entry['url'] = site_url('/dashboard/courses/lesson/' . $lessonId . '/visual/' . rawurlencode($visualId));

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Concept visual uploaded and attached.',
            'visual'  => $entry,
        ], 201);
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
}
