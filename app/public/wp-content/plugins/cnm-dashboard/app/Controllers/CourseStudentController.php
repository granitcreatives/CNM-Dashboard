<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Contracts\MediaProviderInterface;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * Course Student REST and Web Controller
 *
 * Manages student learning catalogue, lesson playback delivery, secure time-limited session tokens,
 * resume positions, and idempotent completion verification.
 */
class CourseStudentController {
    protected CourseRepository $courseRepo;
    protected LectureProgressRepository $progressRepo;
    protected MediaProviderInterface $mediaProvider;
    protected AuthorizationService $auth;
    protected EntitlementRepository $entitlementRepo;
    protected View $view;
    protected ?\CNM\Dashboard\Database\LearningLedgerRepository $ledgerRepo = null;
    protected bool $ledgerRepoExplicitlySet = false;

    public function __construct(
        CourseRepository $courseRepo,
        LectureProgressRepository $progressRepo,
        MediaProviderInterface $mediaProvider,
        AuthorizationService $auth,
        EntitlementRepository $entitlementRepo,
        View $view,
        ?\CNM\Dashboard\Database\LearningLedgerRepository $ledgerRepo = null
    ) {
        $this->courseRepo = $courseRepo;
        $this->progressRepo = $progressRepo;
        $this->mediaProvider = $mediaProvider;
        $this->auth = $auth;
        $this->entitlementRepo = $entitlementRepo;
        $this->view = $view;
        $this->ledgerRepo = $ledgerRepo;
        if ($ledgerRepo !== null) {
            $this->ledgerRepoExplicitlySet = true;
        }
    }

    /**
     * Explicitly set or clear the LearningLedgerRepository dependency (for dependency injection or test isolation).
     */
    public function setLedgerRepository(?\CNM\Dashboard\Database\LearningLedgerRepository $ledgerRepo): void {
        $this->ledgerRepo = $ledgerRepo;
        $this->ledgerRepoExplicitlySet = true;
    }

    /**
     * Resolve the LearningLedgerRepository dependency.
     */
    protected function resolveLedgerRepository(): ?\CNM\Dashboard\Database\LearningLedgerRepository {
        if ($this->ledgerRepoExplicitlySet) {
            return $this->ledgerRepo;
        }
        if (function_exists('cnm_app')) {
            try {
                return cnm_app(\CNM\Dashboard\Database\LearningLedgerRepository::class);
            } catch (\Throwable $e) {
                return null;
            }
        }
        if (class_exists(\CNM\Dashboard\App\Container::class)) {
            try {
                return \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\LearningLedgerRepository::class);
            } catch (\Throwable $e) {
                return null;
            }
        }
        return null;
    }

    /**
     * Resolve target student ID safely.
     */
    protected function resolveTargetStudentId(WP_REST_Request $request, int $currentUserId): int {
        $params = $this->extractParams($request);
        $target = isset($params['student_id']) ? (int) $params['student_id'] : 0;

        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if (!$target && $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $target = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if (!$target) {
            $target = $currentUserId;
        }

        return $target;
    }

    /**
     * Verify caller relationship and authority over target student.
     *
     * @param int    $currentUserId
     * @param int    $targetStudentId
     * @param string $mode 'read' or 'write'
     * @return bool
     */
    protected function authorizeCaller(int $currentUserId, int $targetStudentId, string $mode = 'read'): bool {
        if ($currentUserId <= 0 || $targetStudentId <= 0) {
            return false;
        }

        // Administrator has full bypass
        if (user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator')) {
            return true;
        }

        // Self
        if ($currentUserId === $targetStudentId) {
            return true;
        }

        // Parent: strictly read-only
        if ($this->auth->isParentOf($currentUserId, $targetStudentId)) {
            return $mode === 'read';
        }

        // Mismatched / cross-student caller fails closed
        return false;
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
        $all = array_merge($params, $request->get_query_params(), $request->get_url_params());
        foreach ($request->get_params() as $k => $v) {
            if (!isset($all[$k])) {
                $all[$k] = $v;
            }
        }
        return $all;
    }

    /**
     * Extract Concept Library query parameters directly from URL and query parameters
     * without reading residual raw body payloads.
     */
    protected function extractLibraryQueryParams(WP_REST_Request $request): array {
        return array_merge($request->get_url_params(), $request->get_query_params());
    }

    /**
     * Student Course Catalogue: returns published courses with active entitlements.
     */
    public function catalogue(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized student access.'], 403);
        }

        $courses = $this->courseRepo->getAccessibleCourses($targetStudentId);
        $summary = $this->progressRepo->getStudentSummary($targetStudentId);

        return new WP_REST_Response([
            'success'          => true,
            'student_id'       => $targetStudentId,
            'courses'          => $courses,
            'learning_summary' => $summary,
        ], 200);
    }

    protected function isAdminPreviewRequested(?WP_REST_Request $request = null): bool {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return false;
        }
        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        if (!$isAdmin) {
            return false;
        }
        if ($request !== null) {
            $params = $this->extractParams($request);
            if (!empty($params['preview']) && (string) $params['preview'] === '1') {
                return true;
            }
        }
        return isset($_GET['preview']) && (string) $_GET['preview'] === '1';
    }

    /**
     * Student Course Detail: returns outline of published sections and lessons (or draft preview for admin).
     */
    public function courseDetail(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized student access.'], 403);
        }

        $params = $this->extractParams($request);
        $courseId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($courseId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid course ID.'], 400);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        try {
            $courseOutline = $this->courseRepo->getCourseForStudent($courseId, $targetStudentId, $allowPreview);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Course outline is temporarily unavailable. Please try again.',
            ], 503);
        }
        if (!$courseOutline) {
            return new WP_REST_Response([
                'error'   => 'Access denied.',
                'message' => 'Course is not accessible, published, or student lacks required product entitlement.',
            ], 403);
        }

        return new WP_REST_Response([
            'success' => true,
            'course'  => $courseOutline,
        ], 200);
    }

    /**
     * Student Lesson Detail: returns published lesson metadata with sequential navigation (or draft preview for admin).
     */
    public function lessonView(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized student access.', 'state' => 'access_removed'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        try {
            $lesson = $this->courseRepo->getLessonForStudent($lessonId, $targetStudentId, $allowPreview);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Lesson data is temporarily unavailable. Please try again.',
            ], 503);
        }
        if (!$lesson) {
            return new WP_REST_Response([
                'error'   => 'Access denied.',
                'message' => 'Lesson is not published or student lacks required product entitlement.',
            ], 403);
        }

        $chkPayload = null;
        try {
            $chk = $this->getCheckpointRepo()->getCheckpointByLesson($lessonId, !$allowPreview);
            if ($chk) {
                $chkPayload = $this->getCheckpointRepo()->getStudentCheckpointPayload((int) $chk['id'], $targetStudentId, null, $allowPreview);
            }
        } catch (\Throwable $e) {}

        $lesson['next_step_summary'] = $this->buildReconnectNextStepSummary($lesson, $chkPayload, $targetStudentId, $allowPreview);

        return new WP_REST_Response([
            'success' => true,
            'lesson'  => $lesson,
        ], 200);
    }

    /**
     * Zero-write GET endpoint for live re-validation of lesson supplements (Outline, Visuals, Formula Chart, Handbook, PDF, Captions).
     * Distinguishes: session_expired (401), access_removed (403), unpublished (404), network_error (503), and per-supplement ok/unavailable/none.
     */
    public function getLessonSupplements(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Your session has expired. Please sign in again to access lesson resources.',
            ], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'error'   => 'invalid_lesson_id',
                'state'   => 'unavailable',
                'message' => 'Invalid lesson ID.',
            ], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'You do not have permission to view these lesson resources.',
            ], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');

        try {
            $lessonObj = $this->courseRepo->getLessonById($lessonId);
            $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Lesson resources are temporarily unavailable due to a server error. Please try again.',
            ], 503);
        }

        if (!$lessonObj || !$courseObj) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'This lesson or resource is no longer published.',
            ], 404);
        }

        if (($lessonObj->status !== 'published' || $courseObj->status !== 'published') && !$allowPreview) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'This resource was unpublished after the page was opened.',
            ], 404);
        }

        if (!$allowPreview && !$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $courseObj->product_code)) {
            return new WP_REST_Response([
                'error'          => 'access_removed',
                'state'          => 'access_removed',
                'resource_state' => 'access_removed',
                'message'        => 'Your access to this program is no longer active.',
            ], 403);
        }

        try {
            $lesson = $this->courseRepo->getLessonForStudent($lessonId, $targetStudentId, $allowPreview || $isAdmin);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'          => 'temporarily_unavailable',
                'state'          => 'network_error',
                'resource_state' => 'network_error',
                'message'        => 'Lesson resources are temporarily unavailable due to a server error. Please try again.',
            ], 503);
        }

        if (!$lesson) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'This resource is no longer available.',
            ], 404);
        }

        $requestedResource = isset($params['resource']) ? sanitize_key((string) $params['resource']) : '';
        $expectPublished = isset($params['expect_published']) && (string) $params['expect_published'] === '1';

        if ($requestedResource === 'visuals' && ($lesson['visuals_status'] ?? 'none') === 'none' && $expectPublished) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'Concept visuals were unpublished after the page was opened.',
            ], 404);
        }
        if (($requestedResource === 'formula_chart' || $requestedResource === 'formula-chart') && ($lesson['formula_chart_status'] ?? 'none') === 'none' && $expectPublished) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'Formula Chart was unpublished after the page was opened.',
            ], 404);
        }
        if ($requestedResource === 'handbook' && ($lesson['handbook_status'] ?? 'none') === 'none' && $expectPublished) {
            return new WP_REST_Response([
                'error'          => 'unpublished',
                'state'          => 'unpublished',
                'resource_state' => 'unpublished',
                'message'        => 'Concept Handbook was unpublished after the page was opened.',
            ], 404);
        }

        $resolvedResourceState = 'ok';
        if ($requestedResource === 'visuals') {
            $st = $lesson['visuals_status'] ?? 'none';
            $resolvedResourceState = ($st === 'none') ? 'no_resource_published' : $st;
        } elseif ($requestedResource === 'formula_chart' || $requestedResource === 'formula-chart') {
            $st = $lesson['formula_chart_status'] ?? 'none';
            $resolvedResourceState = ($st === 'none') ? 'no_resource_published' : $st;
        } elseif ($requestedResource === 'handbook') {
            $st = $lesson['handbook_status'] ?? 'none';
            $resolvedResourceState = ($st === 'none') ? 'no_resource_published' : $st;
        }

        return new WP_REST_Response([
            'success'              => true,
            'is_preview'           => $allowPreview,
            'state'                => $resolvedResourceState,
            'resource_state'       => $resolvedResourceState,
            'lesson_id'            => $lessonId,
            'course_id'            => (int) $lesson['course_id'],
            'lesson_title'         => (string) $lesson['title'],
            'section_title'        => (string) ($lesson['section_title'] ?? $lesson['course_title'] ?? ''),
            'subject_name'         => $lesson['subject_name'] ?? null,
            'media_available'      => (bool) ($lesson['media_available'] ?? false),
            'lesson_outline'       => $lesson['lesson_outline'] ?? [],
            'captions_url'         => $lesson['captions_url'] ?? null,
            'captions_status'      => $lesson['captions_status'] ?? 'none',
            'visuals'              => $lesson['visuals'] ?? [],
            'unavailable_visuals'  => $lesson['unavailable_visuals'] ?? [],
            'visuals_status'       => $lesson['visuals_status'] ?? 'none',
            'formula_chart'        => $lesson['formula_chart'] ?? null,
            'formula_chart_status' => $lesson['formula_chart_status'] ?? 'none',
            'handbook'             => $lesson['handbook'] ?? null,
            'handbook_status'      => $lesson['handbook_status'] ?? 'none',
            'pdf_status'           => $lesson['pdf_status'] ?? 'none',
        ], 200);
    }

    /**
     * Request Signed Playback Session: generates signed, time-limited playback session token.
     */
    public function requestPlaybackSession(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        // Playback requires write/interactive authority (parents cannot play for student)
        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'write')) {
            return new WP_REST_Response([
                'error' => 'Forbidden: Interactive playback session required for student.',
                'state' => 'access_removed',
            ], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);

        try {
            $lesson = $this->courseRepo->getLessonById($lessonId);
            $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Video session service is temporarily unavailable. Please try again.',
            ], 503);
        }

        // Verify lesson exists and is published (unless admin preview)
        if (!$lesson || ($lesson->status !== 'published' && !$allowPreview)) {
            return new WP_REST_Response([
                'error' => 'Lesson not available or in draft.',
                'state' => 'unpublished',
            ], 403);
        }

        // Verify course publication and entitlement (unless admin preview)
        if (!$course || ($course->status !== 'published' && !$allowPreview)) {
            return new WP_REST_Response([
                'error' => 'Course not available or in draft.',
                'state' => 'unpublished',
            ], 403);
        }
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response([
                'error' => 'Forbidden: Active course entitlement required.',
                'state' => 'access_removed',
            ], 403);
        }

        try {
            $session = $this->mediaProvider->generatePlaybackSession(
                $targetStudentId,
                $lessonId,
                (string) $lesson->media_reference
            );
            $streamUrl = $session['stream_url'] ?? '';
            if ($streamUrl !== '') {
                $streamUrl = add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), $streamUrl);
                if ($allowPreview) {
                    $streamUrl = add_query_arg('preview', '1', $streamUrl);
                }
            }

            return new WP_REST_Response([
                'success'         => true,
                'lesson_id'       => $lessonId,
                'student_id'      => $targetStudentId,
                'session_token'   => $session['token'],
                'expires_at'      => $session['expires_at'],
                'stream_url'      => $streamUrl,
                'provider'        => $session['provider'],
                'media_available' => $this->courseRepo->checkMediaFileExists((string) $lesson->media_reference),
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'Failed to generate playback session.',
                'state'   => 'network_error',
                'message' => 'Video playback session could not be initialized.',
            ], 500);
        }
    }

    /**
     * Media Stream: validates signed playback session token and delivers protected media stream.
     */
    public function mediaStream(WP_REST_Request $request): WP_REST_Response {
        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        $token = (string) ($params['session_token'] ?? '');
        $studentId = (int) ($params['student_id'] ?? 0);

        if ($lessonId <= 0 || $studentId <= 0 || empty($token)) {
            return new WP_REST_Response(['error' => 'Missing session token or student identifier.'], 403);
        }

        $isValid = $this->mediaProvider->validatePlaybackSession($token, $studentId, $lessonId);
        if (!$isValid) {
            return new WP_REST_Response([
                'error'   => 'Forbidden: Invalid or expired media playback session token.',
                'message' => 'Naked or tampered media streaming requests are strictly prohibited.',
            ], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);

        try {
            $lesson = $this->courseRepo->getLessonById($lessonId);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Media streaming service is temporarily unavailable.',
            ], 503);
        }
        if (!$lesson || ($lesson->status !== 'published' && !$allowPreview)) {
            return new WP_REST_Response(['error' => 'Lesson not available or in draft.', 'state' => 'unpublished'], 403);
        }

        // Caller identity verification: if caller is authenticated in context, ensure authority over target student
        $currentUserId = get_current_user_id();
        if ($currentUserId > 0 && !$this->authorizeCaller($currentUserId, $studentId, 'read')) {
            return new WP_REST_Response([
                'error'   => 'Forbidden: Caller identity mismatch.',
                'state'   => 'access_removed',
                'message' => 'Playback tokens cannot be reused across different student accounts.',
            ], 403);
        }

        // Anonymous access enforcement: an unauthenticated caller must NOT be permitted to stream protected course media
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'Unauthorized: Authentication required.',
                'state'   => 'session_expired',
                'message' => 'Anonymous access to protected course media is strictly prohibited.',
            ], 401);
        }

        // Verify active course entitlement and published state (unless admin preview)
        try {
            $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Media streaming service is temporarily unavailable.',
            ], 503);
        }
        if (!$course || ($course->status !== 'published' && !$allowPreview) || (!$allowPreview && !$this->entitlementRepo->hasAccess($studentId, $course->product_code))) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.', 'state' => 'access_removed'], 403);
        }

        // Locate protected fixture file stored outside public web root
        // Explicit file resolution: unknown or missing references must return 404, never silently fall back
        $mediaRef = !empty($lesson->media_reference) ? trim($lesson->media_reference) : '';
        if (empty($mediaRef)) {
            return new WP_REST_Response(['error' => 'No media reference configured for lesson.'], 404);
        }

        $fixturePath = null;
        if (method_exists($this->mediaProvider, 'resolveFixturePath')) {
            $fixturePath = $this->mediaProvider->resolveFixturePath($mediaRef);
        }

        if (!$fixturePath || !file_exists($fixturePath)) {
            $outsideRoot = defined('ABSPATH')
                ? dirname(untrailingslashit(ABSPATH)) . '/protected_fixtures'
                : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_fixtures';
            $refName = basename($mediaRef);
            if (file_exists($outsideRoot . '/' . $refName)) {
                $fixturePath = $outsideRoot . '/' . $refName;
            } elseif (pathinfo($refName, PATHINFO_EXTENSION) === '' && file_exists($outsideRoot . '/' . $refName . '.mp4')) {
                $fixturePath = $outsideRoot . '/' . $refName . '.mp4';
            }
        }

        if (!$fixturePath || !file_exists($fixturePath)) {
            return new WP_REST_Response(['error' => 'Media fixture file not found on disk.'], 404);
        }

        // Programmatic CLI test compatibility: only return JSON descriptor if running in CLI without Range header
        $rawRange = trim((string) ($_SERVER['HTTP_RANGE'] ?? $request->get_header('range') ?? ''));
        if (php_sapi_name() === 'cli' && empty($rawRange) && (!isset($_GET['stream']) || $_GET['stream'] !== '1')) {
            $response = new WP_REST_Response([
                'status'          => 'streaming_authorized',
                'lesson_id'       => $lessonId,
                'student_id'      => $studentId,
                'media_reference' => $lesson->media_reference,
                'content_type'    => 'video/mp4',
                'accept_ranges'   => 'bytes',
                'file_size'       => filesize($fixturePath),
            ], 200);

            $response->header('Content-Type', 'application/json');
            $response->header('Accept-Ranges', 'bytes');
            $response->header('Cache-Control', 'private, no-store, must-revalidate');
            return $response;
        }

        // Stream real binary video with RFC-compliant HTTP Byte-Range requests support
        $fileSize = filesize($fixturePath);
        $start = 0;
        $end = $fileSize - 1;
        $isRange = false;

        if ($rawRange !== '') {
            // Reject unsupported multi-range requests explicitly
            if (strpos($rawRange, ',') !== false) {
                while (ob_get_level() > 0) ob_end_clean();
                http_response_code(501);
                header('HTTP/1.1 501 Not Implemented');
                header('Accept-Ranges: bytes');
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['error' => 'not_implemented', 'message' => 'Multi-range requests are not supported.']);
                exit;
            }

            if (!preg_match('/^bytes\s*=\s*(.*)$/i', $rawRange, $rangeMatches)) {
                while (ob_get_level() > 0) ob_end_clean();
                http_response_code(416);
                header('HTTP/1.1 416 Range Not Satisfiable');
                header("Content-Range: bytes */{$fileSize}");
                header('Accept-Ranges: bytes');
                exit;
            }

            $rangeSpec = trim($rangeMatches[1]);

            // Suffix range: bytes=-SUFFIX_LENGTH
            if (preg_match('/^-(\d+)$/', $rangeSpec, $suffixMatch)) {
                $suffixLength = (int) $suffixMatch[1];
                if ($suffixLength <= 0) {
                    while (ob_get_level() > 0) ob_end_clean();
                    http_response_code(416);
                    header('HTTP/1.1 416 Range Not Satisfiable');
                    header("Content-Range: bytes */{$fileSize}");
                    header('Accept-Ranges: bytes');
                    exit;
                }
                $start = max(0, $fileSize - $suffixLength);
                $end = $fileSize - 1;
                $isRange = true;
            }
            // Bounded range or Open-ended range: bytes=START- or bytes=START-END
            elseif (preg_match('/^(\d+)-(\d*)$/', $rangeSpec, $boundMatch)) {
                $start = (int) $boundMatch[1];
                $hasEnd = $boundMatch[2] !== '';
                $rawEnd = $hasEnd ? (int) $boundMatch[2] : ($fileSize - 1);

                if ($start >= $fileSize || ($hasEnd && $start > $rawEnd)) {
                    while (ob_get_level() > 0) ob_end_clean();
                    http_response_code(416);
                    header('HTTP/1.1 416 Range Not Satisfiable');
                    header("Content-Range: bytes */{$fileSize}");
                    header('Accept-Ranges: bytes');
                    exit;
                }

                // End beyond EOF: clipped to fileSize - 1
                $end = min($fileSize - 1, $rawEnd);
                $isRange = true;
            } else {
                while (ob_get_level() > 0) ob_end_clean();
                http_response_code(416);
                header('HTTP/1.1 416 Range Not Satisfiable');
                header("Content-Range: bytes */{$fileSize}");
                header('Accept-Ranges: bytes');
                exit;
            }
        }

        $length = $end - $start + 1;

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if ($isRange) {
            http_response_code(206);
            header("HTTP/1.1 206 Partial Content");
            header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
        } else {
            http_response_code(200);
            header("HTTP/1.1 200 OK");
        }

        header('Content-Type: video/mp4');
        header('Accept-Ranges: bytes');
        header("Content-Length: {$length}");
        header('Cache-Control: private, no-store, must-revalidate');

        $fp = fopen($fixturePath, 'rb');
        if ($fp) {
            fseek($fp, $start);
            $bytesRemaining = $length;
            $bufferSize = 65536; // 64KB chunks
            while (!feof($fp) && $bytesRemaining > 0 && connection_status() === CONNECTION_NORMAL) {
                $readSize = min($bufferSize, $bytesRemaining);
                $buffer = fread($fp, $readSize);
                echo $buffer;
                flush();
                $bytesRemaining -= strlen($buffer);
            }
            fclose($fp);
        }
        exit;
    }

    /**
     * Save Playback Progress / Heartbeat.
     */
    public function saveProgress(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized student write access.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        // Fractional media positions are kept so validated coverage is not inflated by rounding.
        $position = (float) ($params['position_seconds'] ?? $params['position'] ?? 0);
        $duration = (int) ($params['duration_seconds'] ?? $params['duration'] ?? 0);
        $telemetry = isset($params['telemetry']) && is_array($params['telemetry']) ? $params['telemetry'] : null;

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        // Verify lesson exists and is published
        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson || $lesson->status !== 'published') {
            return new WP_REST_Response(['error' => 'Lesson not available or in draft.'], 403);
        }

        // Verify entitlement
        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course || !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.', 'error_code' => 'access_inactive'], 403);
        }

        try {
            $prog = $this->progressRepo->recordHeartbeat(
                $targetStudentId,
                $lessonId,
                $position,
                $duration,
                $telemetry
            );

            return new WP_REST_Response([
                'success'  => true,
                'progress' => $prog,
            ], 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'error'   => 'Failed to record playback progress.',
                'message' => 'An unexpected server error occurred while saving playback progress. Please try again.',
            ]);
        }
    }

    /**
     * Mark Lesson Completed with Idempotency & Threshold Verification.
     */
    public function completeLesson(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized student write access.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        $actionId = sanitize_text_field((string) ($params['action_id'] ?? ''));
        $position = (float) ($params['position_seconds'] ?? $params['position'] ?? 0);
        $duration = (int) ($params['duration_seconds'] ?? $params['duration'] ?? 0);
        $telemetry = isset($params['telemetry']) && is_array($params['telemetry']) ? $params['telemetry'] : null;

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Missing stable action_id for idempotent completion.'], 400);
        }

        // Verify lesson exists and is published
        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson || $lesson->status !== 'published') {
            return new WP_REST_Response(['error' => 'Lesson not available or in draft.'], 403);
        }

        // Verify entitlement
        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course || !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.', 'error_code' => 'access_inactive'], 403);
        }

        try {
            $result = $this->progressRepo->recordCompletion(
                $targetStudentId,
                $lessonId,
                $actionId,
                $position,
                $duration,
                $telemetry
            );

            if (empty($result['success'])) {
                return new WP_REST_Response([
                    'error'                   => $result['error'] ?? 'completion_failed',
                    'message'                 => $result['message'] ?? 'Completion failed.',
                    'progress_percent'        => $result['progress_percent'] ?? 0,
                    'effective_threshold_pct' => $result['effective_threshold_pct'] ?? 0,
                ], 400);
            }

            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'error'   => 'Failed to complete lesson.',
                'message' => 'An unexpected server error occurred while completing the lesson. Please try again.',
            ]);
        }
    }

    /**
     * Resolve note access. Private notes belong only to the authenticated student:
     * no parent, admin-switch or cross-student access; the lesson must be published
     * and accessible to that student.
     *
     * @return array{0: int, 1: int, 2: ?WP_REST_Response} [studentId, lessonId, errorResponse]
     */
    protected function resolveOwnNoteContext(WP_REST_Request $request): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [0, 0, new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401)];
        }
        $params = $this->extractParams($request);
        $requested = isset($params['student_id']) ? (int) $params['student_id'] : $currentUserId;
        if ($requested !== $currentUserId) {
            return [0, 0, new WP_REST_Response(['error' => 'Forbidden: Private notes are only available to their owner.'], 403)];
        }
        $lessonId = (int) $request->get_param('id');
        $lesson = $lessonId > 0 ? $this->courseRepo->getLessonById($lessonId) : null;
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course || $lesson->status !== 'published' || $course->status !== 'published'
            || !$this->entitlementRepo->hasAccess($currentUserId, $course->product_code)) {
            return [0, 0, new WP_REST_Response(['error' => 'Forbidden: Lesson not accessible.', 'error_code' => 'access_inactive'], 403)];
        }
        return [$currentUserId, $lessonId, null];
    }

    /**
     * Get the authenticated student's private note for a lesson.
     */
    public function getLessonNote(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $lessonId, $error] = $this->resolveOwnNoteContext($request);
        if ($error) {
            return $error;
        }
        $note = (string) get_user_meta($studentId, 'cnm_lesson_note_' . $lessonId, true);
        return new WP_REST_Response(['success' => true, 'student_id' => $studentId, 'note' => $note], 200);
    }

    /**
     * Save the authenticated student's private note for a lesson.
     */
    public function saveLessonNote(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $lessonId, $error] = $this->resolveOwnNoteContext($request);
        if ($error) {
            return $error;
        }
        $params = $this->extractParams($request);
        $note = sanitize_textarea_field((string)($params['note'] ?? ''));
        $ok = update_user_meta($studentId, 'cnm_lesson_note_' . $lessonId, $note);
        $stored = (string) get_user_meta($studentId, 'cnm_lesson_note_' . $lessonId, true);
        if ($ok === false && $stored !== $note) {
            return new WP_REST_Response(['error' => 'Note could not be saved.'], 500);
        }
        return new WP_REST_Response(['success' => true, 'student_id' => $studentId, 'note' => $stored], 200);
    }

    /* -------------------------------------------------------------------------
     * Web Page Actions (Student Dashboard UI)
     * ---------------------------------------------------------------------- */

    public function showCatalogueWeb(array $params = []): void {
        if (isset($_GET['view'])) {
            $reqView = strtolower(trim((string) $_GET['view']));
            if ($reqView === 'library') {
                $this->showConceptLibraryWeb($params);
                return;
            }
            if ($reqView === 'revisit') {
                $this->showRevisitListWeb($params);
                return;
            }
            if ($reqView === 'doubts' || $reqView === 'doubt') {
                $this->showDoubtsWeb($params);
                return;
            }
        }

        $studentId = get_current_user_id();

        $hasReconnectEntitlement = $this->entitlementRepo->hasAccess($studentId, 'reconnect') || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');
        $trialSubtool = function_exists('cnm_evaluate_subtool_access')
            ? cnm_evaluate_subtool_access($studentId, 'reconnect', 'reconnect_starter', false)
            : ['allowed' => false];
        $isTrialActive = !empty($trialSubtool['allowed']) && ($trialSubtool['tier'] === 'trial_active');
        $targetExam = $this->resolveCanonicalExamStream($studentId);

        $catalogueStatus = 'ok';
        $courses = [];
        try {
            $rawCourses = $this->courseRepo->getAccessibleCourses($studentId);
            $courses = array_values(array_filter($rawCourses, function ($c) {
                $productCode = strtolower(trim((string) ($c['product_code'] ?? 'reconnect')));
                if ($productCode !== 'reconnect') {
                    return false;
                }
                if ($this->isAdminPreviewRequested()) {
                    return true;
                }
                $title = (string) ($c['title'] ?? '');
                $slug = (string) ($c['slug'] ?? '');
                $haystack = $title . ' ' . $slug;
                if (preg_match('/^(?:rf\d+[a-z]?|qa\d*|test[-_\s]*\d*)\b|\b(?:debug\s+course|vertical\s+slice|test\s+fixture)\b/i', $haystack)) {
                    // Do not exclude legitimate test courses like 'Chemical Thermodynamics & Gas Laws for NEET', 'Rotational Motion & Mechanics', or 'Advanced Physics: Modern Physics'
                    return false;
                }
                return true;
            }));
        } catch (\Throwable $e) {
            $catalogueStatus = 'unavailable';
        }

        // Check if subject-specific Chapter Map / availability view is requested via ?subject=
        if (isset($_GET['subject']) && trim((string)$_GET['subject']) !== '') {
            $reqSubjKey = strtolower(trim((string)$_GET['subject']));
            $isUnentitled = (!$hasReconnectEntitlement && empty($courses) && $catalogueStatus === 'ok');
            if ($isUnentitled) {
                wp_die('You do not have an active RECONNECT entitlement to view this subject.', 'Access Denied', ['response' => 403]);
            }

            $canonicalSubjects = $this->getCanonicalSubjectsForStudent($studentId, $courses);
            $matchedSubject = null;
            foreach ($canonicalSubjects as $sName => $sInfo) {
                if (strcasecmp($sInfo['key'], $reqSubjKey) === 0 || strcasecmp($sName, $reqSubjKey) === 0) {
                    $matchedSubject = $sInfo;
                    break;
                }
            }

            if (!$matchedSubject) {
                wp_die('Subject not found: The requested subject is not part of your curriculum.', 'Subject Not Found', ['response' => 404]);
            }

            $subjectCourses = $matchedSubject['courses'] ?? [];
            if (!empty($subjectCourses)) {
                $targetCourseId = 0;
                if (!empty($_GET['course_id']) && is_numeric($_GET['course_id'])) {
                    $reqCid = (int) $_GET['course_id'];
                    foreach ($subjectCourses as $sc) {
                        if ((int) $sc['id'] === $reqCid) {
                            $targetCourseId = $reqCid;
                            break;
                        }
                    }
                }
                if ($targetCourseId <= 0) {
                    $targetCourseId = (int) $subjectCourses[0]['id'];
                }
                $this->showCourseOutlineWeb(['id' => $targetCourseId]);
                return;
            }

            // Entitled subject without published content: render named unpublished state
            $this->showUnpublishedSubjectWeb($studentId, $matchedSubject, $courses, $canonicalSubjects);
            return;
        }

        $summary = null;
        try {
            $summary = $this->progressRepo->getStudentSummary($studentId);
        } catch (\Throwable $e) {
            // Keep summary null if unavailable
        }

        $courseOutlines = [];
        $accessibleCourseIds = [];
        foreach ($courses as $c) {
            $cid = (int) ($c['id'] ?? 0);
            if ($cid > 0) {
                $accessibleCourseIds[] = $cid;
                try {
                    $outline = $this->courseRepo->getCourseForStudent($cid, $studentId);
                    if ($outline) {
                        $courseOutlines[$cid] = $outline;
                    }
                } catch (\Throwable $e) {
                    // Skip failing single outline
                }
            }
        }

        // Deduce returning vs first-visit state truthfully from real database activity
        // Query failures must NOT silently treat student as a first-time user
        $activityStatus = 'ok';
        $hasActivity = false;
        try {
            $hasActivity = $this->courseRepo->hasStudentActivity($studentId, $accessibleCourseIds);
        } catch (\Throwable $e) {
            $activityStatus = 'unavailable';
            $hasActivity = false;
        }

        $isFirstVisit = ($catalogueStatus === 'ok' && $activityStatus === 'ok' && !$hasActivity);
        $isReturning = ($catalogueStatus === 'ok' && $activityStatus === 'ok' && $hasActivity);

        // Find primary Continue Learning lesson across accessible courses using last_played_at DESC
        $continueLearning = null;
        $linkedMission = null;
        $resumeStatus = 'ok';
        if ($isReturning) {
            try {
                $continueLearning = $this->courseRepo->getMostRecentAccessedLessonForStudent($studentId, $accessibleCourseIds);
                if ($continueLearning && is_array($continueLearning)) {
                    if (!empty($continueLearning['title'])) {
                        $continueLearning['title'] = $this->sanitizeReconnectDisplayTitle((string) $continueLearning['title'], 'Concept Lesson');
                    }
                    if (!empty($continueLearning['section_title'])) {
                        $continueLearning['section_title'] = $this->sanitizeReconnectDisplayTitle((string) $continueLearning['section_title'], 'Concept Chapter', true);
                    }
                    if (!empty($continueLearning['id'])) {
                        $linkedMission = $this->resolveLinkedTodayMission($studentId, (int) $continueLearning['id']);
                    }
                }
            } catch (\Throwable $e) {
                $resumeStatus = 'unavailable';
                $continueLearning = null;
            }
        }

        // Build truthful academic subject map & unmapped courses
        $truthfulTaxonomy = $this->buildTruthfulSubjectMap($studentId, $courses, $courseOutlines);
        $subjectMap = $truthfulTaxonomy['mapped_subjects'] ?? [];
        $unmappedCourses = $truthfulTaxonomy['unmapped_courses'] ?? [];

        // Fetch recent bookmarks with honest error status
        $recentBookmarks = [];
        $bookmarksStatus = 'ok';
        try {
            $rawBookmarks = $this->getBookmarkRepo()->getBookmarksForStudent($studentId, 20);
            if (!$this->isAdminPreviewRequested()) {
                $rawBookmarks = array_values(array_filter($rawBookmarks, function ($bm) {
                    return strtolower((string) ($bm['product_code'] ?? 'reconnect')) === 'reconnect';
                }));
            }
            foreach ($rawBookmarks as &$bm) {
                $bmTitle = trim((string) ($bm['title'] ?? ''));
                if (preg_match('/^Moment\s+at\s+([0-9:]+)$/i', $bmTitle, $m) && !empty($bm['lesson_title'])) {
                    $bm['display_title'] = $this->sanitizeReconnectDisplayTitle((string) $bm['lesson_title'], 'Concept Lesson') . ' · ' . $m[1];
                } else {
                    $bm['display_title'] = $this->sanitizeReconnectDisplayTitle($bmTitle, 'Saved moment');
                }
            }
            unset($bm);
            $recentBookmarks = $rawBookmarks;
        } catch (\Throwable $e) {
            $bookmarksStatus = 'unavailable';
        }

        // Fetch recent doubts with honest error status
        $recentDoubts = [];
        $doubtsStatus = 'ok';
        try {
            $doubtRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\DoubtRepository::class) : null;
            if ($doubtRepo) {
                $recentDoubts = $doubtRepo->getDoubtsForStudent($studentId, [], 20);
            }
        } catch (\Throwable $e) {
            $doubtsStatus = 'unavailable';
        }

        $firstCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
        $chapterMapUrl = $firstCourseId > 0
            ? site_url('/dashboard/courses/' . $firstCourseId)
            : site_url('/dashboard/courses');

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        $pilotReadiness = [];
        try {
            $pilotReadiness = (new \CNM\Dashboard\App\Services\Curriculum\PilotReadinessService())->getReadinessReport();
        } catch (\Throwable $e) {
            $pilotReadiness = [];
        }
        echo $this->view->render('courses/catalogue', [
            'title'             => 'CNM RECONNECT · Concept Learning',
            'breadcrumb'        => 'Workspace / RECONNECT / Home',
            'context'           => 'reconnect',
            'active_target'     => 'home',
            'chapter_map_url'   => $chapterMapUrl,
            'courses'           => $courses,
            'pilotReadiness'    => $pilotReadiness,
            'courseOutlines'    => $courseOutlines,
            'summary'           => $summary,
            'activity_status'   => $activityStatus,
            'is_first_visit'    => $isFirstVisit,
            'is_returning'      => $isReturning,
            'continue_learning' => $continueLearning,
            'resume_status'     => $resumeStatus,
            'linked_mission'    => $linkedMission,
            'has_reconnect_entitlement' => ($hasReconnectEntitlement || $isTrialActive),
            'is_trial_active'   => $isTrialActive,
            'target_exam'       => $targetExam,
            'subject_map'       => $subjectMap,
            'unmapped_courses'  => $unmappedCourses,
            'catalogue_status'  => $catalogueStatus,
            'recentBookmarks'   => $recentBookmarks,
            'bookmarks_status'  => $bookmarksStatus,
            'recentDoubts'      => $recentDoubts,
            'doubts_status'     => $doubtsStatus,
            'studentId'         => $studentId,
            'app_css_url'       => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'        => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    public function showCourseOutlineWeb(array $params = []): void {
        $studentId = get_current_user_id();
        $rawId = $params['id'] ?? '';
        $courseId = is_numeric($rawId) ? (int)$rawId : 0;
        if ($courseId <= 0 && !empty($rawId)) {
            $courseBySlug = $this->courseRepo->getCourseBySlug((string)$rawId);
            if ($courseBySlug) {
                $courseId = (int)$courseBySlug->id;
            }
        }

        if ($courseId <= 0) {
            wp_safe_redirect(site_url('/dashboard/courses'));
            exit;
        }

        $allowPreview = $this->isAdminPreviewRequested();
        try {
            $course = $this->courseRepo->getCourseForStudent($courseId, $studentId, $allowPreview);
        } catch (\Throwable $e) {
            wp_die('Course outline is temporarily unavailable. Please retry shortly.', 'Temporarily Unavailable', ['response' => 503]);
        }

        if (!$course) {
            wp_die('Course not found or you lack active product entitlement.', 'Access Denied', ['response' => 403]);
        }

        $allCourses = [];
        try {
            $allCourses = $this->courseRepo->getAccessibleCourses($studentId);
        } catch (\Throwable $e) {
            $allCourses = [];
        }

        $canonicalSubjects = $this->getCanonicalSubjectsForStudent($studentId, $allCourses);
        $chapterMapUrl = site_url('/dashboard/courses/' . $courseId);

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        echo $this->view->render('courses/outline', [
            'title'             => esc_html($course['title']) . ' · Chapter Map · CNM RECONNECT',
            'breadcrumb'        => 'Workspace / RECONNECT / ' . $course['title'],
            'context'           => 'reconnect',
            'active_target'     => 'chapter_map',
            'chapter_map_url'   => $chapterMapUrl,
            'course'            => $course,
            'allCourses'        => $allCourses,
            'canonicalSubjects' => $canonicalSubjects,
            'isAdminPreview'    => $allowPreview,
            'studentId'         => $studentId,
            'app_css_url'       => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'        => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    /**
     * Show dedicated named unpublished subject availability view.
     */
    protected function showUnpublishedSubjectWeb(int $studentId, array $subjectInfo, array $allCourses, array $canonicalSubjects): void {
        $subjectName = $subjectInfo['name'] ?? 'Subject';
        $allowPreview = $this->isAdminPreviewRequested();
        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;

        $emptyCourse = [
            'id'                       => 0,
            'title'                    => $subjectName,
            'subject_name'             => $subjectName,
            'product_code'             => 'reconnect',
            'taxonomy_status'          => 'mapped',
            'sections'                 => [],
            'unsectioned_lessons'      => [],
            'total_lessons'            => 0,
            'completed_lessons'        => 0,
            'overall_progress_percent' => 0.0,
            'progress_status'          => 'ok',
        ];

        echo $this->view->render('courses/outline', [
            'title'             => esc_html($subjectName) . ' · Chapter map · CNM RECONNECT',
            'breadcrumb'        => 'Workspace / RECONNECT / ' . $subjectName,
            'context'           => 'reconnect',
            'active_target'     => 'chapter_map',
            'chapter_map_url'   => site_url('/dashboard/courses?subject=' . rawurlencode($subjectInfo['key'] ?? '')),
            'course'            => $emptyCourse,
            'allCourses'        => $allCourses,
            'canonicalSubjects' => $canonicalSubjects,
            'isAdminPreview'    => $allowPreview,
            'studentId'         => $studentId,
            'app_css_url'       => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'        => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    /**
     * Resolve canonical exam stream for student (NEET, JEE, or empty string if not configured).
     *
     * @param int $studentId
     * @return string 'NEET', 'JEE', or ''
     */
    protected function resolveCanonicalExamStream(int $studentId): string {
        // 1. Check explicit cnm_dream_target user meta
        $dt = get_user_meta($studentId, 'cnm_dream_target', true);
        if (is_array($dt) && (!empty($dt['exam_type']) || !empty($dt['exam_label']))) {
            $raw = strtoupper(trim(($dt['exam_type'] ?? '') . ' ' . ($dt['exam_label'] ?? '')));
            $hasNeet = (strpos($raw, 'NEET') !== false);
            $hasJee  = (strpos($raw, 'JEE') !== false);
            if ($hasNeet) {
                return 'NEET';
            }
            if ($hasJee) {
                return 'JEE';
            }
        }

        // 2. Next check cnm_target_exam user meta
        $metaExam = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true)));
        if ($metaExam !== '') {
            $hasNeet = (strpos($metaExam, 'NEET') !== false);
            $hasJee  = (strpos($metaExam, 'JEE') !== false);
            if ($hasNeet) {
                return 'NEET';
            }
            if ($hasJee) {
                return 'JEE';
            }
        }

        // 3. Otherwise return empty string (CRITICAL: do NOT manufacture subjects when both metas are empty)
        return '';
    }

    /**
     * Sanitize student-facing display title for RECONNECT.
     *
     * @param string $raw
     * @param string $fallback
     * @param bool   $stripSectionPrefix
     * @return string
     */
    protected function sanitizeReconnectDisplayTitle(string $raw, string $fallback = '', bool $stripSectionPrefix = false): string {
        $clean = trim(sanitize_text_field($raw));
        // Strip QA markers
        $clean = (string) preg_replace('/\s*\[[^\]]*(?:Founder|Demo|QA|Test)[^\]]*\]\s*/i', ' ', $clean);
        $clean = (string) preg_replace('/\s*\([^)]*(?:Founder|Demo|QA|Test)[^)]*\)\s*/i', ' ', $clean);
        // Strip internal code prefixes
        $clean = (string) preg_replace('/^(?:RF\d+[A-Z]?|QA\d*|TEST[-_\s]*\d*)[\s:._-]+/i', '', trim($clean));
        if ($stripSectionPrefix) {
            $clean = (string) preg_replace('/^Section\s+\d+\s*:\s*/i', '', trim($clean));
        }
        $clean = trim($clean);

        // Check for short internal codes
        if (preg_match('/^(?:[A-Z]{1,3}\d{1,3}|P\d+|C\d+|B\d+|M\d+)$/i', $clean) || (strlen($clean) < 4 && $fallback !== '')) {
            return $fallback;
        }

        if ($clean === '' || preg_match('/^(?:drill\s+lesson|test\s+lesson|sample\s+lesson|debug\s+course|test\s+course|sample\s+course|lesson\s*\d*)$/i', $clean) || preg_match('/\b(?:debug|fixture|dummy)\b/i', $clean)) {
            return $fallback;
        }

        return $clean;
    }

    /**
     * Get canonical subjects for student based on target exam and accessible courses.
     */
    protected function getCanonicalSubjectsForStudent(int $studentId, array $accessibleCourses): array {
        $exam = $this->resolveCanonicalExamStream($studentId);
        $isNeet = ($exam === 'NEET');
        $isJee = ($exam === 'JEE');

        if ($isNeet) {
            $baseSubjects = ['Physics', 'Chemistry', 'Biology'];
        } elseif ($isJee) {
            $baseSubjects = ['Physics', 'Chemistry', 'Mathematics'];
        } else {
            // Target exam unknown / not configured: do not manufacture subjects unless student has accessible courses
            $baseSubjects = [];
            foreach ($accessibleCourses as $ac) {
                $cSubj = trim((string) ($ac['subject_name'] ?? ''));
                if ($cSubj !== '' && !in_array($cSubj, $baseSubjects, true)) {
                    $baseSubjects[] = $cSubj;
                }
            }
        }

        $subjects = [];
        foreach ($baseSubjects as $sName) {
            $matchedCourses = [];
            foreach ($accessibleCourses as $ac) {
                $cSubj = trim((string) ($ac['subject_name'] ?? ''));
                if (strcasecmp($cSubj, $sName) === 0) {
                    $matchedCourses[] = $ac;
                }
            }
            $iconKey = match (strtolower($sName)) {
                'physics' => 'physics',
                'chemistry' => 'chemistry',
                'mathematics', 'math' => 'mathematics',
                'biology' => 'biology',
                default => 'physics',
            };
            $primaryCourse = !empty($matchedCourses) ? $matchedCourses[0] : null;
            $subjects[$sName] = [
                'name'                  => $sName,
                'key'                   => strtolower(sanitize_title($sName)),
                'icon_key'              => $iconKey,
                'primary_course'        => $primaryCourse,
                'courses'               => $matchedCourses,
                'course_id'             => $primaryCourse ? (int) $primaryCourse['id'] : null,
                'has_published_lessons' => $primaryCourse ? ((int) ($primaryCourse['total_lessons'] ?? 0) > 0) : false,
                'course_url'            => $primaryCourse ? site_url('/dashboard/courses/' . (int) $primaryCourse['id']) : site_url('/dashboard/courses?subject=' . strtolower(sanitize_title($sName))),
            ];
        }

        // Add any accessible courses whose subjects are outside baseSubjects
        foreach ($accessibleCourses as $ac) {
            $cSubj = trim((string) ($ac['subject_name'] ?? ''));
            if ($cSubj !== '' && !isset($subjects[$cSubj])) {
                $iconKey = match (strtolower($cSubj)) {
                    'physics' => 'physics',
                    'chemistry' => 'chemistry',
                    'mathematics', 'math' => 'mathematics',
                    'biology' => 'biology',
                    default => 'physics',
                };
                $subjects[$cSubj] = [
                    'name'                  => $cSubj,
                    'key'                   => strtolower(sanitize_title($cSubj)),
                    'icon_key'              => $iconKey,
                    'primary_course'        => $ac,
                    'courses'               => [$ac],
                    'course_id'             => (int) $ac['id'],
                    'has_published_lessons' => ((int) ($ac['total_lessons'] ?? 0) > 0),
                    'course_url'            => site_url('/dashboard/courses/' . (int) $ac['id']),
                ];
            }
        }

        return $subjects;
    }

    /**
     * Resolve whether a lesson is part of today's canonical power_planner task queue.
     * Matches canonical task/source contract, validates source_type, parses lesson ID via exact regex,
     * and excludes cancelled/ineligible commitments.
     */
    protected function resolveLinkedTodayMission(int $studentId, int $lessonId): ?array {
        if ($studentId <= 0 || $lessonId <= 0) {
            return null;
        }
        $todayDate = current_time('Y-m-d');
        global $wpdb;
        $utsTable = $wpdb->prefix . 'cnm_universal_tool_states';
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT data FROM {$utsTable} WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (!empty($wpdb->last_error)) {
            throw new \RuntimeException('Database error checking planner missions: ' . $wpdb->last_error);
        }
        if (!$row || empty($row['data'])) {
            return null;
        }
        $plan = json_decode((string) $row['data'], true);
        if (!is_array($plan) || empty($plan['planner'][$todayDate]['blocks']) || !is_array($plan['planner'][$todayDate]['blocks'])) {
            return null;
        }

        $recognizedLessonTypes = ['reconnect_lesson', 'lesson', 'concept_lesson', 'concept', 'lecture'];

        foreach ($plan['planner'][$todayDate]['blocks'] as $block) {
            if (!is_array($block)) {
                continue;
            }

            // Exclude cancelled/dropped/ineligible commitments per existing planner policy
            $status = strtolower(trim((string) ($block['status'] ?? 'pending')));
            if (in_array($status, ['cancelled', 'dropped', 'ineligible', 'skipped'], true)) {
                continue;
            }

            $sourceType = strtolower(trim((string) ($block['source_type'] ?? $block['type'] ?? '')));
            $srcId = (int) ($block['source_id'] ?? 0);
            $lessonRef = (int) ($block['lesson_id'] ?? 0);
            $rawUrl = trim((string) ($block['source_url'] ?? $block['url'] ?? ''));

            $isExplicitLessonType = in_array($sourceType, $recognizedLessonTypes, true);

            // Canonical Contract Check 1: Explicit lesson_id property
            if ($lessonRef > 0 && $lessonRef === $lessonId) {
                return [
                    'id'             => (string) ($block['id'] ?? ''),
                    'title'          => (string) ($block['title'] ?? 'Today\'s mission'),
                    'scheduled_date' => $todayDate,
                    'view_url'       => site_url('/dashboard/refocus/daily-missions?return_date=' . $todayDate . '&mission_id=' . rawurlencode((string) ($block['id'] ?? ''))),
                ];
            }

            // Canonical Contract Check 2: Typed source_id with explicit recognized lesson source type
            // Missing or empty source_type must NOT match arbitrary source_id
            if ($isExplicitLessonType && $srcId > 0 && $srcId === $lessonId) {
                return [
                    'id'             => (string) ($block['id'] ?? ''),
                    'title'          => (string) ($block['title'] ?? 'Today\'s mission'),
                    'scheduled_date' => $todayDate,
                    'view_url'       => site_url('/dashboard/refocus/daily-missions?return_date=' . $todayDate . '&mission_id=' . rawurlencode((string) ($block['id'] ?? ''))),
                ];
            }

            // Canonical Contract Check 3: Valid URL path matching /courses/lesson/{id}
            // Uses ~ delimiter (never unescaped #) and parses URL components safely
            // Accepts only supported local lesson URLs: valid relative canonical path or matching configured site origin/base path
            if ($rawUrl !== '') {
                // If source_type is present and explicitly unrelated (e.g. mock_autopsy, quiz, bug_tracker), exclude
                $isUnrelatedType = ($sourceType !== '' && !$isExplicitLessonType);
                if (!$isUnrelatedType) {
                    $parsedUrl = parse_url($rawUrl);
                    if ($parsedUrl !== false && is_array($parsedUrl)) {
                        $isOriginAllowed = true;
                        $isAbsoluteUrl = (!empty($parsedUrl['host']) || !empty($parsedUrl['scheme']));

                        $siteUrl = function_exists('site_url') ? site_url() : '';
                        $parsedSite = parse_url($siteUrl);
                        $siteScheme = strtolower($parsedSite['scheme'] ?? 'http');
                        $siteHost = strtolower($parsedSite['host'] ?? '');
                        $siteEffectivePort = !empty($parsedSite['port'])
                            ? (int) $parsedSite['port']
                            : ($siteScheme === 'https' ? 443 : 80);
                        $sitePath = trim(parse_url($siteUrl, PHP_URL_PATH) ?? '', '/');

                        if ($isAbsoluteUrl) {
                            $urlScheme = strtolower($parsedUrl['scheme'] ?? '');
                            $urlHost = strtolower($parsedUrl['host'] ?? '');
                            $urlEffectivePort = !empty($parsedUrl['port'])
                                ? (int) $parsedUrl['port']
                                : ($urlScheme === 'https' ? 443 : ($urlScheme === 'http' ? 80 : 0));

                            // Compare complete normalized origin against site_url():
                            // 1. Scheme
                            if ($urlScheme !== $siteScheme) {
                                $isOriginAllowed = false;
                            }
                            // 2. Case-insensitive hostname
                            if ($isOriginAllowed && $urlHost !== $siteHost) {
                                $isOriginAllowed = false;
                            }
                            // 3. Effective port, including implicit HTTP 80 / HTTPS 443
                            // Does not validate ports only when the incoming URL specifies one
                            if ($isOriginAllowed && $urlEffectivePort !== $siteEffectivePort) {
                                $isOriginAllowed = false;
                            }
                        }

                        if ($isOriginAllowed) {
                            $path = $parsedUrl['path'] ?? '';
                            if ($path === '' && empty($parsedUrl['host'])) {
                                $path = $rawUrl;
                            }

                            $normPath = '/' . ltrim($path, '/');

                            // When the configured site has a base path:
                            if ($sitePath !== '') {
                                $basePrefix = '/' . $sitePath . '/';
                                $baseExact = '/' . $sitePath;
                                if ($isAbsoluteUrl) {
                                    // Require absolute URLs to respect the configured base path
                                    if ($normPath === $baseExact) {
                                        $normPath = '/';
                                    } elseif (strncmp($normPath, $basePrefix, strlen($basePrefix)) === 0) {
                                        $normPath = '/' . substr($normPath, strlen($basePrefix));
                                    } else {
                                        $isOriginAllowed = false;
                                    }
                                } else {
                                    // Relative paths: strip base path prefix if present
                                    if (strncmp($normPath, $basePrefix, strlen($basePrefix)) === 0) {
                                        $normPath = '/' . substr($normPath, strlen($basePrefix));
                                    }
                                }
                            }

                            // Match only supported local canonical lesson paths:
                            // Must start strictly with /dashboard/courses/lesson/{id} or /courses/lesson/{id}
                            // Rejects external origins and unrelated prefixed paths (e.g. /unrelated/dashboard/courses/lesson/{id})
                            if ($isOriginAllowed && preg_match('~^/(?:dashboard/)?courses/lesson/(\d+)(?:[/?#]|$)~i', $normPath, $m)) {
                                $matchedUrlId = (int) $m[1];
                                if ($matchedUrlId === $lessonId) {
                                    return [
                                        'id'             => (string) ($block['id'] ?? ''),
                                        'title'          => (string) ($block['title'] ?? 'Today\'s mission'),
                                        'scheduled_date' => $todayDate,
                                        'view_url'       => site_url('/dashboard/refocus/daily-missions?return_date=' . $todayDate . '&mission_id=' . rawurlencode((string) ($block['id'] ?? ''))),
                                    ];
                                }
                            }
                        }
                    }
                }
            }
        }
        return null;
    }

    /**
     * Build truthful academic subject map from accessible courses and canonical taxonomy metadata.
     * Separates canonical mapped subjects from courses awaiting academic mapping.
     */
    protected function buildTruthfulSubjectMap(int $studentId, array $courses, array $courseOutlines): array {
        $exam = $this->resolveCanonicalExamStream($studentId);
        $isNeet = ($exam === 'NEET');
        $isJee = ($exam === 'JEE');

        if ($isNeet) {
            $baseSubjectNames = ['Physics', 'Chemistry', 'Biology'];
        } elseif ($isJee) {
            $baseSubjectNames = ['Physics', 'Chemistry', 'Mathematics'];
        } else {
            // Target exam unknown / not configured: do not manufacture subjects unless courses exist
            $baseSubjectNames = [];
        }

        $mappedSubjects = [];
        foreach ($baseSubjectNames as $sName) {
            $iconKey = match (strtolower($sName)) {
                'physics' => 'physics',
                'chemistry' => 'chemistry',
                'mathematics', 'math' => 'mathematics',
                'biology' => 'biology',
                default => 'physics',
            };
            $mappedSubjects[$sName] = [
                'key'               => strtolower(sanitize_title($sName)),
                'name'              => $sName,
                'icon_key'          => $iconKey,
                'primary_course'    => null,
                'courses'           => [],
                'chapters_count'    => 0,
                'lessons_count'     => 0,
                'taxonomy_status'   => 'mapped',
                'content_published' => false,
            ];
        }

        $unmappedCourses = [];

        foreach ($courses as $c) {
            $cid = (int) ($c['id'] ?? 0);
            $outline = $courseOutlines[$cid] ?? $c;
            $subjName = trim((string) ($outline['subject_name'] ?? $c['subject_name'] ?? ''));

            // If an unmapped course has 100% of its published sections mapped to a single canonical subject_name, map it to that subject
            if (($subjName === '' || ($outline['taxonomy_status'] ?? '') === 'mapping_pending') && !empty($outline['sections']) && is_array($outline['sections'])) {
                $sectionSubjects = [];
                foreach ($outline['sections'] as $sec) {
                    $sSubj = trim((string) ($sec['subject_name'] ?? ''));
                    if ($sSubj !== '') {
                        $sectionSubjects[$sSubj] = true;
                    }
                }
                if (count($sectionSubjects) === 1) {
                    $subjName = array_key_first($sectionSubjects);
                }
            }

            if ($subjName === '' || ($outline['taxonomy_status'] ?? '') === 'mapping_pending') {
                $secCount = count($outline['sections'] ?? []);
                $lesCount = (int) ($c['total_lessons'] ?? 0);
                $contentPublished = !empty($outline['sections']) || !empty($outline['unsectioned_lessons']) || $lesCount > 0;

                // Skip unmapped courses that have ZERO published content unless admin preview
                if (!$this->isAdminPreviewRequested() && empty($contentPublished) && $secCount === 0 && $lesCount === 0) {
                    continue;
                }

                $rawTitle = (string) ($c['title'] ?? 'Course ' . $cid);
                $cleanTitle = $this->sanitizeReconnectDisplayTitle($rawTitle, 'Foundational Concept Module');

                // Course is accessible, but has no academic subject taxonomy mapping yet
                $unmappedCourses[] = [
                    'id'                => $cid,
                    'title'             => $cleanTitle,
                    'primary_course'    => $c,
                    'chapters_count'    => $secCount,
                    'lessons_count'     => $lesCount,
                    'taxonomy_status'   => 'mapping_pending',
                    'icon_key'          => 'unmapped',
                    'content_published' => $contentPublished,
                    'course_url'        => site_url('/dashboard/courses/' . $cid),
                ];
                continue;
            }

            // Check if matches an existing canonical subject
            $targetSubjKey = null;
            foreach ($mappedSubjects as $key => $ms) {
                if (strcasecmp($ms['name'], $subjName) === 0) {
                    $targetSubjKey = $key;
                    break;
                }
            }

            if (!$targetSubjKey) {
                // Subject from taxonomy outside base list (e.g. Biology for JEE student or vice-versa)
                $iconKey = match (strtolower($subjName)) {
                    'physics' => 'physics',
                    'chemistry' => 'chemistry',
                    'mathematics', 'math' => 'mathematics',
                    'biology' => 'biology',
                    default => 'physics',
                };
                $targetSubjKey = $subjName;
                $mappedSubjects[$subjName] = [
                    'key'               => strtolower(sanitize_title($subjName)),
                    'name'              => $subjName,
                    'icon_key'          => $iconKey,
                    'primary_course'    => null,
                    'courses'           => [],
                    'chapters_count'    => 0,
                    'lessons_count'     => 0,
                    'taxonomy_status'   => 'mapped',
                    'content_published' => false,
                ];
            }

            if ($mappedSubjects[$targetSubjKey]['primary_course'] === null) {
                $mappedSubjects[$targetSubjKey]['primary_course'] = $c;
            }
            $mappedSubjects[$targetSubjKey]['courses'][] = $c;
            $secCount = count($outline['sections'] ?? []);
            $lesCount = (int) ($c['total_lessons'] ?? 0);
            $mappedSubjects[$targetSubjKey]['chapters_count'] += $secCount;
            $mappedSubjects[$targetSubjKey]['lessons_count'] += $lesCount;
            if ($lesCount > 0 || !empty($outline['sections']) || !empty($outline['unsectioned_lessons'])) {
                $mappedSubjects[$targetSubjKey]['content_published'] = true;
            }
        }

        return [
            'mapped_subjects'  => $mappedSubjects,
            'unmapped_courses' => $unmappedCourses,
        ];
    }

    protected function resolveWebTargetStudentId(int $currentUserId, array $queryParams = []): int {
        $target = isset($queryParams['student_id']) ? (int) $queryParams['student_id'] : (isset($_GET['student_id']) ? (int) $_GET['student_id'] : 0);
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if (!$target && $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $target = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }
        if (!$target) {
            $target = $currentUserId;
        }
        return $target;
    }

    /**
     * Validate and resolve local return context for a lesson workspace.
     * Rejects arbitrary external or unvalidated client-provided return URLs and builds canonical internal return URLs.
     */
    public function resolveValidatedLessonReturnContext(array $lesson, array $queryParams = [], bool $allowPreview = false): array {
        $courseId = (int) ($lesson['course_id'] ?? 0);
        $chapterQuery = [];

        if (!empty($queryParams['subject']) && is_string($queryParams['subject'])) {
            $subClean = trim(sanitize_text_field($queryParams['subject']));
            if ($subClean !== '' && preg_match('/^[a-zA-Z0-9_\-\s]+$/', $subClean)) {
                $chapterQuery['subject'] = $subClean;
            }
        }
        if (!empty($queryParams['exam']) && is_string($queryParams['exam'])) {
            $examCode = trim(sanitize_text_field($queryParams['exam']));
            if (in_array(strtoupper($examCode), ['JEE', 'NEET', 'BOTH', 'JEE MAIN', 'JEE ADVANCED'], true)) {
                $chapterQuery['exam'] = $examCode;
            }
        }
        if (!empty($queryParams['class_level']) && is_string($queryParams['class_level'])) {
            $cls = trim($queryParams['class_level']);
            if (in_array($cls, ['Class 11', 'Class 12', '11', '12'], true)) {
                $chapterQuery['class_level'] = $cls;
            }
        }
        if (!empty($queryParams['filter']) && is_string($queryParams['filter'])) {
            $flt = sanitize_key($queryParams['filter']);
            if (in_array($flt, ['all', 'in_progress', 'not_started', 'viewed', 'completed'], true)) {
                $chapterQuery['filter'] = $flt;
            }
        }
        if (isset($queryParams['q']) && is_string($queryParams['q']) && trim($queryParams['q']) !== '') {
            $chapterQuery['q'] = substr(sanitize_text_field($queryParams['q']), 0, 80);
        }
        if ($allowPreview) {
            $chapterQuery['preview'] = '1';
        }

        $currentUserId = get_current_user_id();
        $resolvedStudentId = $currentUserId > 0 ? $this->resolveWebTargetStudentId($currentUserId, $queryParams) : 0;
        $targetStudentId = ($currentUserId > 0 && $resolvedStudentId > 0 && $this->authorizeCaller($currentUserId, $resolvedStudentId, 'read'))
            ? (int) $resolvedStudentId
            : 0;
        if ($targetStudentId > 0 && !empty($queryParams['student_id']) && is_numeric($queryParams['student_id']) && (int) $queryParams['student_id'] === $targetStudentId && $targetStudentId !== (int) $currentUserId) {
            $chapterQuery['student_id'] = (string) $targetStudentId;
        }

        $chapterBaseUrl = $courseId > 0
            ? site_url('/dashboard/courses/' . $courseId)
            : site_url('/dashboard/courses');
        $chapterUrl = !empty($chapterQuery) ? add_query_arg($chapterQuery, $chapterBaseUrl) : $chapterBaseUrl;

        $rawReturnTo = isset($queryParams['return_to']) && is_string($queryParams['return_to'])
            ? trim($queryParams['return_to'])
            : '';

        $allowedDestinations = [
            'chapter_map'    => ['path' => '/dashboard/courses/' . $courseId, 'label' => 'Return to chapter'],
            'reconnect_home' => ['path' => '/dashboard/courses', 'label' => 'Return to RECONNECT Home'],
            'home'           => ['path' => '/dashboard/courses', 'label' => 'Return to RECONNECT Home'],
            'library'        => ['path' => '/dashboard/courses/library', 'label' => 'Return to Concept Library'],
            'revisit'        => ['path' => '/dashboard/courses/revisit', 'label' => 'Return to My Revisit List'],
            'plan'           => ['path' => '/dashboard/refocus/weekly-planner', 'label' => 'Return to Plan'],
            'refocus_home'   => ['path' => '/dashboard/refocus', 'label' => 'Return to REFOCUS'],
            'rank_snapshot'  => ['path' => '/dashboard/refocus/rank-snapshot', 'label' => 'Return to Rank Snapshot'],
            'blueprint'      => ['path' => '/dashboard/refocus/blueprint', 'label' => 'Return to 90-Day Blueprint'],
            'weekly_planner' => ['path' => '/dashboard/refocus/weekly-planner', 'label' => 'Return to Weekly Planner'],
            'daily_missions' => ['path' => '/dashboard/refocus/daily-missions', 'label' => 'Return to Daily Missions'],
            'mission'        => ['path' => '/dashboard/refocus/daily-missions', 'label' => 'Return to Daily Missions'],
            'focus_blocks'   => ['path' => '/dashboard/refocus/focus-blocks', 'label' => 'Return to Focus Block'],
        ];
        $deferredSliceDestinations = [];

        $wasRejected = false;
        $fallbackUsed = false;
        if (!empty($queryParams['return_url']) && is_string($queryParams['return_url'])) {
            $wasRejected = true;
        }
        $resolvedKey = 'chapter_map';
        if ($rawReturnTo !== '') {
            if (isset($allowedDestinations[$rawReturnTo]) && !preg_match('/[:\/\\\\\.]/', $rawReturnTo)) {
                $resolvedKey = $rawReturnTo;
            } elseif (isset($deferredSliceDestinations[$rawReturnTo])) {
                $resolvedKey = $courseId > 0 ? 'chapter_map' : 'reconnect_home';
                $fallbackUsed = true;
            } else {
                $wasRejected = true;
            }
        }

        $preservedQuery = $chapterQuery;
        if ($resolvedKey !== 'chapter_map') {
            $preservedQuery['return_to'] = $resolvedKey;
        }
        if (!empty($queryParams['return_date']) && is_string($queryParams['return_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $queryParams['return_date'])) {
            $preservedQuery['return_date'] = $queryParams['return_date'];
        }
        if (!empty($queryParams['task_id']) && is_numeric($queryParams['task_id']) && (int) $queryParams['task_id'] > 0) {
            $preservedQuery['task_id'] = (string) (int) $queryParams['task_id'];
        }
        if (!empty($queryParams['mission_id']) && is_string($queryParams['mission_id']) && preg_match('/^[a-zA-Z0-9_\-]+$/', $queryParams['mission_id'])) {
            $preservedQuery['mission_id'] = $queryParams['mission_id'];
        }
        if (!empty($queryParams['focus_task_id']) && is_string($queryParams['focus_task_id']) && preg_match('/^[a-zA-Z0-9_\-]+$/', $queryParams['focus_task_id'])) {
            $preservedQuery['focus_task_id'] = $queryParams['focus_task_id'];
        }
        if (!empty($queryParams['focus_session_id']) && is_string($queryParams['focus_session_id']) && preg_match('/^[a-zA-Z0-9_\-]+$/', $queryParams['focus_session_id'])) {
            $preservedQuery['focus_session_id'] = $queryParams['focus_session_id'];
        }
        if (!empty($queryParams['block_id']) && is_string($queryParams['block_id']) && preg_match('/^[a-zA-Z0-9_\-]+$/', $queryParams['block_id'])) {
            $preservedQuery['block_id'] = $queryParams['block_id'];
        }
        if (!empty($queryParams['chapter_id']) && (is_numeric($queryParams['chapter_id']) || is_string($queryParams['chapter_id'])) && preg_match('/^[a-zA-Z0-9_\-]+$/', (string) $queryParams['chapter_id'])) {
            $preservedQuery['chapter_id'] = (string) $queryParams['chapter_id'];
        }
        if (!empty($queryParams['lesson_id']) && (is_numeric($queryParams['lesson_id']) || is_string($queryParams['lesson_id'])) && preg_match('/^[a-zA-Z0-9_\-]+$/', (string) $queryParams['lesson_id'])) {
            $preservedQuery['lesson_id'] = (string) $queryParams['lesson_id'];
        }
        if (!empty($queryParams['subtopic_id']) && (is_numeric($queryParams['subtopic_id']) || is_string($queryParams['subtopic_id'])) && preg_match('/^[a-zA-Z0-9_\-]+$/', (string) $queryParams['subtopic_id'])) {
            $preservedQuery['subtopic_id'] = (string) $queryParams['subtopic_id'];
        }

        $fromReconnectLessonId = 0;
        if (!empty($queryParams['from_reconnect_lesson']) && is_numeric($queryParams['from_reconnect_lesson']) && (int) $queryParams['from_reconnect_lesson'] > 0) {
            $fromReconnectLessonId = (int) $queryParams['from_reconnect_lesson'];
            $preservedQuery['from_reconnect_lesson'] = (string) $fromReconnectLessonId;
        }

        $fromReconnectTab = '';
        if (!empty($queryParams['from_reconnect_tab']) && is_string($queryParams['from_reconnect_tab'])) {
            $rawTab = sanitize_key($queryParams['from_reconnect_tab']);
            $allowedTabs = ['video', 'visuals', 'formula-chart', 'handbook', 'notes', 'explore', 'checkpoint', 'key-idea'];
            if (in_array($rawTab, $allowedTabs, true)) {
                $fromReconnectTab = $rawTab;
                $preservedQuery['from_reconnect_tab'] = $fromReconnectTab;
            }
        }

        $practiceEntry = '';
        if (!empty($queryParams['practice_entry']) && is_string($queryParams['practice_entry'])) {
            $rawEntry = sanitize_key($queryParams['practice_entry']);
            if (in_array($rawEntry, ['attempt', 'solution'], true)) {
                $practiceEntry = $rawEntry;
                $preservedQuery['practice_entry'] = $practiceEntry;
            }
        }

        // Preserve Concept Library return state (search query, subject/chapter/type filters, and list item position)
        $libReturnArgs = [];
        if ($resolvedKey === 'library') {
            $rawLibQ = isset($queryParams['lib_q']) && is_string($queryParams['lib_q'])
                ? rawurldecode($queryParams['lib_q'])
                : (isset($queryParams['q']) && is_string($queryParams['q']) ? rawurldecode($queryParams['q']) : '');
            $cleanLibQ = substr(trim(sanitize_text_field($rawLibQ)), 0, 100);
            if ($cleanLibQ !== '') {
                $libReturnArgs['q'] = rawurlencode($cleanLibQ);
                $preservedQuery['lib_q'] = rawurlencode($cleanLibQ);
            }

            $rawLibSubj = isset($queryParams['lib_subject']) && is_string($queryParams['lib_subject'])
                ? $queryParams['lib_subject']
                : (isset($queryParams['subject']) && is_string($queryParams['subject']) ? $queryParams['subject'] : '');
            $cleanLibSubj = strtolower(trim(sanitize_text_field($rawLibSubj)));
            if ($cleanLibSubj !== '' && $cleanLibSubj !== 'all' && preg_match('/^[a-z0-9_\-]+$/', $cleanLibSubj)) {
                $libReturnArgs['subject'] = $cleanLibSubj;
                $preservedQuery['lib_subject'] = $cleanLibSubj;
            }

            $rawLibChap = isset($queryParams['lib_chapter']) && is_string($queryParams['lib_chapter'])
                ? $queryParams['lib_chapter']
                : (isset($queryParams['chapter']) && is_string($queryParams['chapter']) ? $queryParams['chapter'] : '');
            $cleanLibChap = strtolower(trim(sanitize_text_field($rawLibChap)));
            if ($cleanLibChap !== '' && $cleanLibChap !== 'all' && preg_match('/^[a-z0-9_\-]+$/', $cleanLibChap)) {
                $libReturnArgs['chapter'] = $cleanLibChap;
                $preservedQuery['lib_chapter'] = $cleanLibChap;
            }

            $rawLibType = isset($queryParams['lib_type']) && is_string($queryParams['lib_type'])
                ? $queryParams['lib_type']
                : (isset($queryParams['type']) && is_string($queryParams['type']) ? $queryParams['type'] : '');
            $cleanLibType = strtolower(trim(sanitize_key($rawLibType)));
            if (in_array($cleanLibType, ['visual', 'formula_chart', 'handbook'], true)) {
                $libReturnArgs['type'] = $cleanLibType;
                $preservedQuery['lib_type'] = $cleanLibType;
            }

            $rawLibItem = isset($queryParams['lib_item']) && is_string($queryParams['lib_item'])
                ? $queryParams['lib_item']
                : (isset($queryParams['item']) && is_string($queryParams['item']) ? $queryParams['item'] : '');
            $cleanLibItem = trim(sanitize_text_field($rawLibItem));
            if ($cleanLibItem !== '' && preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cleanLibItem)) {
                $libReturnArgs['item'] = $cleanLibItem;
                $preservedQuery['lib_item'] = $cleanLibItem;
            }
        }

        // Preserve My Revisit List return state (category filter, subject filter, and list item position)
        $revReturnArgs = [];
        if ($resolvedKey === 'revisit') {
            $rawRevCat = isset($queryParams['rev_category']) && is_string($queryParams['rev_category'])
                ? $queryParams['rev_category']
                : (isset($queryParams['category']) && is_string($queryParams['category']) ? $queryParams['category'] : '');
            $cleanRevCat = strtolower(trim(sanitize_key($rawRevCat)));
            if (in_array($cleanRevCat, ['saved', 'unclear', 'checks'], true)) {
                $revReturnArgs['category'] = $cleanRevCat;
                $preservedQuery['rev_category'] = $cleanRevCat;
            }

            $rawRevSubj = isset($queryParams['rev_subject']) && is_string($queryParams['rev_subject'])
                ? $queryParams['rev_subject']
                : (isset($queryParams['subject']) && is_string($queryParams['subject']) ? $queryParams['subject'] : '');
            $cleanRevSubj = strtolower(trim(sanitize_text_field($rawRevSubj)));
            if ($cleanRevSubj !== '' && $cleanRevSubj !== 'all' && preg_match('/^[a-z0-9_\-]+$/', $cleanRevSubj)) {
                $revReturnArgs['subject'] = $cleanRevSubj;
                $preservedQuery['rev_subject'] = $cleanRevSubj;
            }

            $rawRevItem = isset($queryParams['rev_item']) && is_string($queryParams['rev_item'])
                ? $queryParams['rev_item']
                : (isset($queryParams['item']) && is_string($queryParams['item']) ? $queryParams['item'] : '');
            $cleanRevItem = trim(sanitize_text_field($rawRevItem));
            if ($cleanRevItem !== '' && preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cleanRevItem)) {
                $revReturnArgs['item'] = $cleanRevItem;
                $preservedQuery['rev_item'] = $cleanRevItem;
            }
            if ($allowPreview) {
                $revReturnArgs['preview'] = '1';
            }
        }

        $primaryUrl = $chapterUrl;
        $primaryLabel = 'Return to chapter';
        if ($resolvedKey === 'reconnect_home' || $resolvedKey === 'home') {
            $homeArgs = [];
            if (!empty($chapterQuery['exam'])) {
                $homeArgs['exam'] = $chapterQuery['exam'];
            }
            if (!empty($chapterQuery['subject'])) {
                $homeArgs['subject'] = $chapterQuery['subject'];
            }
            if (!empty($preservedQuery['student_id'])) {
                $homeArgs['student_id'] = $preservedQuery['student_id'];
            }
            $primaryUrl = !empty($homeArgs) ? add_query_arg($homeArgs, site_url('/dashboard/courses')) : site_url('/dashboard/courses');
            $primaryLabel = $allowedDestinations[$resolvedKey]['label'];
        } elseif ($resolvedKey === 'library') {
            if (!empty($preservedQuery['student_id'])) {
                $libReturnArgs['student_id'] = $preservedQuery['student_id'];
            }
            $baseLibUrl = site_url('/dashboard/courses/library');
            $primaryUrl = !empty($libReturnArgs) ? add_query_arg($libReturnArgs, $baseLibUrl) : $baseLibUrl;
            $primaryLabel = $allowedDestinations['library']['label'];
        } elseif ($resolvedKey === 'revisit') {
            if (!empty($preservedQuery['student_id'])) {
                $revReturnArgs['student_id'] = $preservedQuery['student_id'];
            }
            $baseRevUrl = site_url('/dashboard/courses/revisit');
            $primaryUrl = !empty($revReturnArgs) ? add_query_arg($revReturnArgs, $baseRevUrl) : $baseRevUrl;
            $primaryLabel = $allowedDestinations['revisit']['label'];
        } elseif ($resolvedKey !== 'chapter_map') {
            $destArgs = [];
            if (!empty($preservedQuery['student_id'])) {
                $destArgs['student_id'] = $preservedQuery['student_id'];
            }
            if (!empty($preservedQuery['return_date'])) {
                $destArgs['date'] = $preservedQuery['return_date'];
            }
            if (!empty($preservedQuery['task_id'])) {
                $destArgs['task_id'] = $preservedQuery['task_id'];
            }
            if (!empty($preservedQuery['mission_id'])) {
                $destArgs['mission_id'] = $preservedQuery['mission_id'];
            }
            if (!empty($preservedQuery['focus_task_id'])) {
                $destArgs['focus_task_id'] = $preservedQuery['focus_task_id'];
            }
            if (!empty($preservedQuery['focus_session_id'])) {
                $destArgs['focus_session_id'] = $preservedQuery['focus_session_id'];
            }
            $baseDest = site_url($allowedDestinations[$resolvedKey]['path']);
            $primaryUrl = !empty($destArgs) ? add_query_arg($destArgs, $baseDest) : $baseDest;
            $primaryLabel = $allowedDestinations[$resolvedKey]['label'];
        }

        $reconnectLessonReturn = null;
        $isReinforceLesson = strtolower((string) ($lesson['product_code'] ?? '')) === 'reinforce';

        if ($isReinforceLesson && $fromReconnectLessonId > 0 && $this->courseRepo && $targetStudentId > 0) {
            $fromSummary = $this->courseRepo->getLessonSummaryForStudent($fromReconnectLessonId, $targetStudentId, $allowPreview);
            if ($fromSummary && !empty($fromSummary['is_accessible']) && strtolower((string) $fromSummary['product_code']) === 'reconnect') {
                $reconnectArgs = $preservedQuery;
                unset($reconnectArgs['from_reconnect_lesson'], $reconnectArgs['from_reconnect_tab'], $reconnectArgs['practice_entry']);
                if ($fromReconnectTab !== '') {
                    $reconnectArgs['tab'] = $fromReconnectTab;
                }
                $reconnectReturnUrl = !empty($reconnectArgs)
                    ? add_query_arg($reconnectArgs, site_url('/dashboard/courses/lesson/' . $fromReconnectLessonId))
                    : site_url('/dashboard/courses/lesson/' . $fromReconnectLessonId);
                $reconnectLessonReturn = [
                    'lesson_id' => $fromReconnectLessonId,
                    'title'     => (string) $fromSummary['title'],
                    'url'       => $reconnectReturnUrl,
                    'label'     => '← Back to RECONNECT Concept Lesson',
                ];
            }
        }

        return [
            'return_to'               => $resolvedKey,
            'primary_key'             => $resolvedKey,
            'requested_return_to'     => $rawReturnTo !== '' ? $rawReturnTo : 'chapter_map',
            'was_rejected'            => $wasRejected,
            'fallback_used'           => $fallbackUsed,
            'chapter_url'             => $chapterUrl,
            'chapter_label'           => 'Return to chapter',
            'mission_url'             => ($resolvedKey === 'mission' || $resolvedKey === 'daily_missions') ? $primaryUrl : null,
            'primary_url'             => $primaryUrl,
            'primary_label'           => $primaryLabel,
            'query_args'              => $preservedQuery,
            'return_query_args'       => $preservedQuery,
            'reconnect_lesson_return' => $reconnectLessonReturn,
            'from_reconnect_lesson'   => $fromReconnectLessonId > 0 ? $fromReconnectLessonId : null,
            'from_reconnect_tab'      => $fromReconnectTab !== '' ? $fromReconnectTab : null,
            'practice_entry'          => $practiceEntry !== '' ? $practiceEntry : null,
        ];
    }

    /**
     * Build separated viewing, first-attempt check, and later practice summary records for RECONNECT lesson end.
     */
    public function buildReconnectNextStepSummary(array $lesson, ?array $checkpointPayload, int $studentId, bool $allowPreview = false): array {
        // 1. Viewing Exposure
        $progress = is_array($lesson['progress'] ?? null) ? $lesson['progress'] : [];
        $isCompleted = (bool) ($progress['is_completed'] ?? false);
        $coveragePct = round((float) ($progress['coverage_percent'] ?? 0.0), 1);
        $watchedSec = round((float) ($progress['watched_seconds'] ?? 0.0), 1);
        $viewingState = $isCompleted ? 'completed' : ($watchedSec > 0 || $coveragePct > 0 ? 'in_progress' : 'not_started');

        if ($isCompleted) {
            $viewingLabel = 'Viewed · 100% coverage';
        } elseif ($viewingState === 'in_progress') {
            $viewingLabel = "In progress · {$coveragePct}% watched";
        } else {
            $viewingLabel = 'Not watched yet';
        }

        $viewing = [
            'is_completed'     => $isCompleted,
            'coverage_percent' => $coveragePct,
            'watched_seconds'  => $watchedSec,
            'state'            => $viewingState,
            'status_label'     => $viewingLabel,
        ];

        // 2. First-Attempt Check
        $firstAttemptSum = is_array($checkpointPayload['first_attempt_summary'] ?? null) ? $checkpointPayload['first_attempt_summary'] : null;
        $hasCheckpoint = ($checkpointPayload !== null);
        $attempted = (bool) ($firstAttemptSum['attempted'] ?? false);
        $correctCount = (int) ($firstAttemptSum['correct_count'] ?? 0);
        $totalQuestions = (int) ($firstAttemptSum['total_questions'] ?? ($checkpointPayload['total_questions'] ?? 0));
        $scorePct = (float) ($firstAttemptSum['score_percentage'] ?? 0.0);
        $passingPct = (float) ($checkpointPayload['passing_percentage'] ?? 80.0);
        $passed = ($attempted && $scorePct >= $passingPct);
        $isIndependent = $firstAttemptSum['is_independent_first_attempt'] ?? null;

        if (!$hasCheckpoint) {
            $chkState = 'no_checkpoint';
            $chkLabel = 'No concept check on this lesson';
        } elseif (!$attempted) {
            $chkState = 'not_attempted';
            $chkLabel = 'First-attempt check: Not attempted yet';
        } elseif ($passed) {
            $chkState = 'passed';
            $chkLabel = "First-attempt check: {$correctCount} of {$totalQuestions} correct (" . round($scorePct) . "% · Passed)";
        } else {
            $chkState = 'needs_review';
            $chkLabel = "First-attempt check: {$correctCount} of {$totalQuestions} correct (" . round($scorePct) . "% · Needs review)";
        }

        $firstAttemptCheck = [
            'has_checkpoint'               => $hasCheckpoint,
            'attempted'                    => $attempted,
            'correct_count'                => $correctCount,
            'total_questions'              => $totalQuestions,
            'score_percentage'             => $scorePct,
            'passed'                       => $passed,
            'is_independent_first_attempt' => $isIndependent,
            'state'                        => $chkState,
            'status_label'                 => $chkLabel,
        ];

        // 3. Later Practice & Retries
        $practiceRetriesCount = (int) ($firstAttemptSum['practice_attempts_count'] ?? 0);
        $latestRetryCorrect = null;
        $latestRetryTotal = null;
        $latestRetryScorePct = null;

        $allAttempts = is_array($checkpointPayload['all_attempts'] ?? null) ? $checkpointPayload['all_attempts'] : [];
        foreach ($allAttempts as $attRow) {
            if ((int) ($attRow['attempt_number'] ?? 0) > 1 && ($attRow['status'] ?? '') === 'completed') {
                $latestRetryCorrect = (int) ($attRow['correct_count'] ?? 0);
                $latestRetryTotal = (int) ($attRow['total_questions'] ?? 0);
                $latestRetryScorePct = (float) ($attRow['score_percentage'] ?? 0.0);
            }
        }

        $linkedReinforceAttempted = false;
        $linkedReinforceIndependentlySolved = 0;
        $linkedReinforceTotalQuestions = 0;
        $linkedReinforceAssistedCount = 0;
        $linkedReinforceSolutionViewedCount = 0;

        $linkedPracticeId = !empty($lesson['linked_practice_lesson']['id']) ? (int) $lesson['linked_practice_lesson']['id'] : 0;
        if ($linkedPracticeId > 0 && function_exists('cnm_app')) {
            try {
                $practiceCtrl = cnm_app(\CNM\Dashboard\App\Controllers\PracticeLoopController::class);
                if ($practiceCtrl) {
                    $pState = $practiceCtrl->buildState($studentId, $linkedPracticeId);
                    $firstPrac = $pState['first_attempt_summary'] ?? ($pState['summary'] ?? null);
                    if ($firstPrac) {
                        $linkedReinforceAttempted = true;
                        $linkedReinforceIndependentlySolved = (int) ($firstPrac['independently_solved'] ?? 0);
                        $linkedReinforceTotalQuestions = (int) ($firstPrac['total_questions'] ?? 0);
                        $counts = $firstPrac['counts'] ?? [];
                        $firstAssisted = (int) (($counts['assisted_correct'] ?? 0) + ($counts['assisted_incorrect'] ?? 0));
                        $firstSolution = (int) (($counts['solution_viewed_correct'] ?? 0) + ($counts['solution_viewed_incorrect'] ?? 0));
                        if (!empty($firstPrac['questions']) && is_array($firstPrac['questions'])) {
                            $qAssisted = 0;
                            $qSolution = 0;
                            foreach ($firstPrac['questions'] as $qItem) {
                                if (!empty($qItem['solution_viewed']) || ($qItem['mode'] ?? '') === 'solution_viewed') {
                                    $qSolution++;
                                } elseif (!empty($qItem['hint_viewed']) || ($qItem['mode'] ?? '') === 'assisted') {
                                    $qAssisted++;
                                }
                            }
                            $firstAssisted = max($firstAssisted, $qAssisted);
                            $firstSolution = max($firstSolution, $qSolution);
                        }
                        $linkedReinforceAssistedCount = $firstAssisted;
                        $linkedReinforceSolutionViewedCount = $firstSolution;
                    } elseif (!empty($pState['active_attempt_status'])) {
                        $linkedReinforceAttempted = true;
                    }

                    // Inspect completed retry summary counts and per-question flags (attempt_number > 1)
                    if (!empty($pState['summary']) && (int) ($pState['attempt_number'] ?? 1) > 1) {
                        $retryCounts = $pState['summary']['counts'] ?? [];
                        $retryAssisted = (int) (($retryCounts['assisted_correct'] ?? 0) + ($retryCounts['assisted_incorrect'] ?? 0));
                        $retrySolution = (int) (($retryCounts['solution_viewed_correct'] ?? 0) + ($retryCounts['solution_viewed_incorrect'] ?? 0));
                        if (!empty($pState['summary']['questions']) && is_array($pState['summary']['questions'])) {
                            $rqAssisted = 0;
                            $rqSolution = 0;
                            foreach ($pState['summary']['questions'] as $rqItem) {
                                if (!empty($rqItem['solution_viewed']) || ($rqItem['mode'] ?? '') === 'solution_viewed') {
                                    $rqSolution++;
                                } elseif (!empty($rqItem['hint_viewed']) || ($rqItem['mode'] ?? '') === 'assisted') {
                                    $rqAssisted++;
                                }
                            }
                            $retryAssisted = max($retryAssisted, $rqAssisted);
                            $retrySolution = max($retrySolution, $rqSolution);
                        }
                        $linkedReinforceAssistedCount += $retryAssisted;
                        $linkedReinforceSolutionViewedCount += $retrySolution;
                    }

                    // Inspect active in-progress retry engagement (solution_viewed / hint_viewed)
                    if (!empty($pState['engagement']) && is_array($pState['engagement'])) {
                        $engAssisted = 0;
                        $engSolution = 0;
                        foreach ($pState['engagement'] as $qid => $st) {
                            if (!empty($st['solution_viewed']) || ($st['mode'] ?? '') === 'solution_viewed') {
                                $engSolution++;
                            } elseif (!empty($st['hint_viewed']) || ($st['mode'] ?? '') === 'assisted') {
                                $engAssisted++;
                            }
                        }
                        if ((int) ($pState['attempt_number'] ?? 1) > 1) {
                            $linkedReinforceAssistedCount += $engAssisted;
                            $linkedReinforceSolutionViewedCount += $engSolution;
                        } else {
                            $linkedReinforceAssistedCount = max($linkedReinforceAssistedCount, $engAssisted);
                            $linkedReinforceSolutionViewedCount = max($linkedReinforceSolutionViewedCount, $engSolution);
                        }
                    }
                }
            } catch (\Throwable $e) {}
        }

        $laterParts = [];
        if ($practiceRetriesCount > 0 && $latestRetryTotal !== null) {
            $laterParts[] = "Practice after feedback: {$practiceRetriesCount} retry ({$latestRetryCorrect} of {$latestRetryTotal})";
        }
        if ($linkedReinforceAttempted) {
            $reinfPart = "Linked REINFORCE: {$linkedReinforceIndependentlySolved} of {$linkedReinforceTotalQuestions} solved independently";
            if ($linkedReinforceSolutionViewedCount > 0) {
                $reinfPart .= " ({$linkedReinforceSolutionViewedCount} solution viewed)";
            }
            $laterParts[] = $reinfPart;
        }

        if (empty($laterParts)) {
            $laterLabel = 'No practice after feedback or linked practice recorded yet';
        } else {
            $laterLabel = implode(' · ', $laterParts);
        }

        $laterPractice = [
            'practice_retries_count'                 => $practiceRetriesCount,
            'latest_retry_correct'                   => $latestRetryCorrect,
            'latest_retry_total'                     => $latestRetryTotal,
            'latest_retry_score_percentage'          => $latestRetryScorePct,
            'linked_reinforce_attempted'             => $linkedReinforceAttempted,
            'linked_reinforce_independently_solved'  => $linkedReinforceIndependentlySolved,
            'linked_reinforce_total_questions'       => $linkedReinforceTotalQuestions,
            'linked_reinforce_assisted_count'        => $linkedReinforceAssistedCount,
            'linked_reinforce_solution_viewed_count' => $linkedReinforceSolutionViewedCount,
            'status_label'                           => $laterLabel,
        ];

        return [
            'viewing'             => $viewing,
            'first_attempt_check' => $firstAttemptCheck,
            'later_practice'      => $laterPractice,
        ];
    }

    public function showLessonWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }
        $studentId = $this->resolveWebTargetStudentId($currentUserId);
        if (!$this->authorizeCaller($currentUserId, $studentId, 'read')) {
            wp_die('Forbidden: Unauthorized student workspace access.', 'Access Denied', ['response' => 403]);
        }

        $lessonId = (int) ($params['id'] ?? 0);
        $allowPreview = $this->isAdminPreviewRequested();

        try {
            $lesson = $this->courseRepo->getLessonForStudent($lessonId, $studentId, $allowPreview);
        } catch (\Throwable $e) {
            wp_die('This lesson is temporarily unavailable due to a service error. Please try again shortly.', 'Service Unavailable', ['response' => 503]);
        }
        if (!$lesson) {
            wp_die('Lesson not found or you lack active product entitlement.', 'Access Denied', ['response' => 403]);
        }

        // Generate signed playback session for real video player.
        // No silent fallback media: a lesson without a media reference renders no stream.
        try {
            $lessonObj = $this->courseRepo->getLessonById($lessonId);
        } catch (\Throwable $e) {
            wp_die('This lesson is temporarily unavailable due to a service error. Please try again shortly.', 'Service Unavailable', ['response' => 503]);
        }
        $mediaRef = !empty($lessonObj->media_reference) ? (string) $lessonObj->media_reference : '';
        $streamUrl = '';
        if ($mediaRef !== '' && !empty($lesson['media_available'])) {
            $session = $this->mediaProvider->generatePlaybackSession($studentId, $lessonId, $mediaRef);
            $streamUrl = $session['stream_url'] ?? '';
        }
        if (!empty($streamUrl)) {
            $streamUrl = add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), $streamUrl);
            if ($allowPreview) {
                $streamUrl = add_query_arg('preview', '1', $streamUrl);
            }
        }

        $checkpoint = null;
        $checkpointPayload = null;
        try {
            $requestedScope = (isset($_GET['scope']) && $_GET['scope'] === 'chapter') ? 'chapter' : null;
            $checkpoint = $this->getCheckpointRepo()->getCheckpointByLesson($lessonId, !$allowPreview, $requestedScope);
            if ($checkpoint) {
                $viewAttempt = isset($_GET['attempt']) ? (int) $_GET['attempt'] : null;
                $checkpointPayload = $this->getCheckpointRepo()->getStudentCheckpointPayload((int) $checkpoint['id'], $studentId, $viewAttempt, $allowPreview);
            }
        } catch (\Throwable $e) {}

        $existingReviewPrompts = [];
        $existingReviewUids = [];
        try {
            $rqRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class) : null;
            if ($rqRepo) {
                $rqData = $rqRepo->getItemsForStudent($studentId, true);
                foreach ($rqData['items'] ?? [] as $rIt) {
                    if (!empty($rIt['item_uid'])) {
                        $existingReviewUids[] = trim((string) $rIt['item_uid']);
                    }
                    if (!empty($rIt['recall_prompt'])) {
                        $existingReviewPrompts[] = trim((string) $rIt['recall_prompt']);
                    }
                }
            }
        } catch (\Throwable $e) {}

        $doubts = [];
        $doubtDrafts = [];
        try {
            $doubtRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\DoubtRepository::class) : null;
            if ($doubtRepo) {
                $doubts = $doubtRepo->getDoubtsForLesson($lessonId, $studentId);
                // Private drafts belong strictly to the authenticated student owner (never exposed to parents or staff)
                if ($currentUserId === $studentId && method_exists($doubtRepo, 'getDraftsForLesson')) {
                    $doubtDrafts = $doubtRepo->getDraftsForLesson($lessonId, $studentId);
                }
            }
        } catch (\Throwable $e) {}

        $isParentViewer = $this->isParentCaller($currentUserId, $studentId);

        $bookmarks = [];
        try {
            $rawBookmarks = $this->getBookmarkRepo()->getBookmarksForLesson($studentId, $lessonId);
            $bookmarks = $this->enrichBookmarksWithSourceStatus($rawBookmarks, $lessonId, $lesson, $allowPreview);
            if ($isParentViewer) {
                foreach ($bookmarks as &$bmRow) {
                    if (!empty($bmRow['note'])) {
                        $bmRow['note'] = '[Private to student]';
                    }
                }
                unset($bmRow);
            }
        } catch (\Throwable $e) {}

        $exploration = null;
        try {
            $exploration = $this->getExplorationRepo()->getClientSafeExplorationPayload(
                $studentId,
                $lessonId,
                $isParentViewer,
                $allowPreview
            );
        } catch (\Throwable $e) {}

        $lessonUnderstanding = null;
        try {
            $lessonUnderstanding = $this->getExplorationRepo()->getLessonUnderstandingState(
                $studentId,
                $lessonId,
                $isParentViewer
            );
        } catch (\Throwable $e) {}

        // REINFORCE: server-authoritative practice state (engagement, revealed hints/solutions, reassessments)
        $practiceState = null;
        $productCodeLower = strtolower((string) ($lesson['product_code'] ?? 'reconnect'));
        if ($productCodeLower === 'reinforce') {
            try {
                $practiceState = cnm_app(\CNM\Dashboard\App\Controllers\PracticeLoopController::class)->buildState($studentId, $lessonId);
            } catch (\Throwable $e) {
                $practiceState = ['error' => 'unavailable', 'engagement' => [], 'revealed' => [], 'reassessments' => [], 'attempt_number' => null];
            }
        }

        $returnContext = $this->resolveValidatedLessonReturnContext($lesson, is_array($_GET) ? $_GET : [], $allowPreview);
        $returnQueryArgs = $returnContext['return_query_args'] ?? [];
        $lesson['next_step_summary'] = $this->buildReconnectNextStepSummary($lesson, $checkpointPayload, $studentId, $allowPreview);

        $nextAction = null;
        if (!empty($lesson['next_lesson'])) {
            $nextBaseUrl = site_url('/dashboard/courses/lesson/' . (int) $lesson['next_lesson']['id']);
            $nextAction = [
                'type'  => 'next_lesson',
                'title' => (string) $lesson['next_lesson']['title'],
                'url'   => !empty($returnQueryArgs) ? add_query_arg($returnQueryArgs, $nextBaseUrl) : $nextBaseUrl,
                'label' => 'Continue to Next Lesson',
            ];
        } else {
            $nextAction = [
                'type'  => 'course_complete',
                'title' => 'Course Outline',
                'url'   => $returnContext['chapter_url'],
                'label' => 'Return to Chapter Map',
            ];
        }

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        $courseTitle = $lesson['course_title'] ?? 'Course';
        $courseOutline = null;
        try {
            $courseOutline = $this->courseRepo->getCourseForStudent((int) $lesson['course_id'], $studentId, $allowPreview);
        } catch (\Throwable $e) {}
        $savedNote = (!$isParentViewer && (int) $currentUserId === (int) $studentId)
            ? (string) get_user_meta($studentId, 'cnm_lesson_note_' . $lessonId, true)
            : '';

        $isReconnect = ($productCodeLower === 'reconnect');
        $shellContext = $isReconnect ? 'reconnect' : 'dashboard';
        $shellActiveTarget = $isReconnect ? 'chapter_map' : ($productCodeLower === 'reinforce' ? 'practice' : 'learn');

        echo $this->view->render('courses/lesson-player', [
            'title'                   => esc_html($lesson['title']) . ' - CNM ' . strtoupper($productCodeLower),
            'breadcrumb'              => 'Workspace / Learn / ' . $courseTitle . ' / ' . $lesson['title'],
            'context'                 => $shellContext,
            'active_target'           => $shellActiveTarget,
            'course'                  => $courseOutline,
            'chapter_map_url'         => $returnContext['chapter_url'],
            'returnContext'           => $returnContext,
            'lesson'                  => $lesson,
            'courseOutline'           => $courseOutline,
            'savedNote'               => $savedNote,
            'studentId'               => $studentId,
            'isAdminPreview'          => $allowPreview,
            'stream_url'              => $streamUrl,
            'rest_nonce'              => wp_create_nonce('wp_rest'),
            'checkpoint'              => $checkpointPayload,
            'existing_review_prompts' => $existingReviewPrompts,
            'existing_review_uids'    => $existingReviewUids,
            'doubts'                  => $doubts,
            'doubtDrafts'             => $doubtDrafts,
            'bookmarks'               => $bookmarks,
            'exploration'             => $exploration,
            'understanding'           => $lessonUnderstanding,
            'isParentViewer'          => $isParentViewer,
            'practiceState'           => $practiceState,
            'mediaPlaceholder'        => ($this->mediaProvider instanceof \CNM\Dashboard\Services\Media\LocalFixtureMediaProvider),
            'nextAction'              => $nextAction,
            'app_css_url'             => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'              => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    /**
     * Web Page Route: View or download protected lesson PDF resource.
     * Enforces active login, publication status (or staff ?preview=1), and product entitlement.
     *
     * @param array $params
     */
    public function streamLessonResourceWeb(array $params = []): void {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            wp_die('Unauthorized: Login required to access course resources.', 'Unauthorized', ['response' => 401]);
        }

        $lessonId = (int) ($params['id'] ?? 0);
        if ($lessonId <= 0) {
            wp_die('Invalid lesson ID.', 'Bad Request', ['response' => 400]);
        }

        try {
            $lesson = $this->courseRepo->getLessonById($lessonId);
            $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        } catch (\Throwable $e) {
            wp_die('Resource is temporarily unavailable due to a service error.', 'Service Unavailable', ['response' => 503]);
        }

        if (!$lesson) {
            wp_die('Lesson not found.', 'Not Found', ['response' => 404]);
        }
        if (!$course) {
            wp_die('Course not found.', 'Not Found', ['response' => 404]);
        }

        $targetStudentId = $this->resolveWebTargetStudentId($userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            wp_die('Forbidden: Caller not authorized for target student.', 'Access Denied', ['response' => 403]);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        $allowPreview = $this->isAdminPreviewRequested();

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            if (!$allowPreview) {
                wp_die('Resource is unavailable or in draft.', 'Access Denied', ['response' => 403]);
            }
        }

        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            wp_die('Active product entitlement required to access this resource.', 'Access Denied', ['response' => 403]);
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (empty($meta['resource_filename'])) {
            wp_die('No resource attached to this lesson.', 'Not Found', ['response' => 404]);
        }

        $storageDir = $this->courseRepo->getProtectedResourcesBaseDir();
        $filePath = $storageDir . '/' . basename((string) $meta['resource_filename']);
        if (!file_exists($filePath) || !is_readable($filePath) || filesize($filePath) <= 0) {
            wp_die('Attached resource file is currently unavailable.', 'Not Found', ['response' => 404]);
        }

        $origName = !empty($meta['resource_original_name']) ? $meta['resource_original_name'] : basename($filePath);
        $download = isset($_GET['download']) && $_GET['download'] === '1';
        $disposition = $download ? 'attachment' : 'inline';

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($origName) . '"');
        header('Content-Length: ' . (string) filesize($filePath));
        header('Cache-Control: private, no-transform, no-store');
        header('X-Content-Type-Options: nosniff');

        readfile($filePath);
        exit;
    }

    /**
     * REST Endpoint: Get details of protected lesson PDF resource.
     */
    public function getLessonResource(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Unauthorized: Login required.',
            ], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));

        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            return new WP_REST_Response([
                'error' => 'Forbidden: Caller not authorized for target student.',
                'state' => 'access_removed',
            ], 403);
        }

        try {
            $lesson = $this->courseRepo->getLessonById($lessonId);
            $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'temporarily_unavailable',
                'state'   => 'network_error',
                'message' => 'Resource service is temporarily unavailable.',
            ], 503);
        }

        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.', 'state' => 'unpublished'], 404);
        }
        if (!$course) {
            return new WP_REST_Response(['error' => 'Course not found.', 'state' => 'unpublished'], 404);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        $allowPreview = $this->isAdminPreviewRequested($request);

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            if (!$allowPreview) {
                return new WP_REST_Response([
                    'error' => 'Forbidden: Resource is in draft or unavailable.',
                    'state' => 'unpublished',
                ], 403);
            }
        }

        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response([
                'error' => 'Forbidden: Active product entitlement required.',
                'state' => 'access_removed',
            ], 403);
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (empty($meta['resource_filename'])) {
            return new WP_REST_Response([
                'error'   => 'no_resource_published',
                'state'   => 'no_resource_published',
                'message' => 'No PDF resource is published for this lesson.',
            ], 404);
        }

        if (!$this->courseRepo->checkProtectedResourceExists((string) $meta['resource_filename'])) {
            return new WP_REST_Response([
                'error'   => 'resource_unavailable',
                'state'   => 'unavailable',
                'message' => 'Attached PDF resource file is currently unavailable.',
            ], 404);
        }

        $previewQuery = $allowPreview ? '?preview=1' : '';
        $downloadQuery = $allowPreview ? '?download=1&preview=1' : '?download=1';

        return new WP_REST_Response([
            'success'  => true,
            'state'    => 'ok',
            'resource' => [
                'title'         => $meta['resource_title'] ?? '',
                'original_name' => $meta['resource_original_name'] ?? '',
                'filesize'      => (int) ($meta['resource_filesize'] ?? 0),
                'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $previewQuery),
                'download_url'  => site_url('/dashboard/courses/lesson/' . $lessonId . '/resource' . $downloadQuery),
            ],
        ], 200);
    }

    protected ?\CNM\Dashboard\Database\CheckpointRepository $checkpointRepo = null;
    protected ?\CNM\Dashboard\Database\LessonBookmarkRepository $bookmarkRepo = null;
    protected ?\CNM\Dashboard\Database\ExplorationRepository $explorationRepo = null;

    public function getCheckpointRepo(): \CNM\Dashboard\Database\CheckpointRepository {
        if (!$this->checkpointRepo) {
            $this->checkpointRepo = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\CheckpointRepository::class);
        }
        return $this->checkpointRepo;
    }

    public function setCheckpointRepo(\CNM\Dashboard\Database\CheckpointRepository $repo): void {
        $this->checkpointRepo = $repo;
    }

    public function getBookmarkRepo(): \CNM\Dashboard\Database\LessonBookmarkRepository {
        if (!$this->bookmarkRepo) {
            if (class_exists(\CNM\Dashboard\App\Container::class)) {
                try {
                    $this->bookmarkRepo = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class);
                } catch (\Throwable $e) {}
            }
            if (!$this->bookmarkRepo) {
                $this->bookmarkRepo = new \CNM\Dashboard\Database\LessonBookmarkRepository();
            }
        }
        return $this->bookmarkRepo;
    }

    public function setBookmarkRepo(\CNM\Dashboard\Database\LessonBookmarkRepository $repo): void {
        $this->bookmarkRepo = $repo;
    }

    public function getExplorationRepo(): \CNM\Dashboard\Database\ExplorationRepository {
        if (!$this->explorationRepo) {
            if (class_exists(\CNM\Dashboard\App\Container::class)) {
                try {
                    $this->explorationRepo = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\ExplorationRepository::class);
                } catch (\Throwable $e) {}
            }
            if (!$this->explorationRepo) {
                $this->explorationRepo = new \CNM\Dashboard\Database\ExplorationRepository();
            }
        }
        return $this->explorationRepo;
    }

    public function setExplorationRepo(\CNM\Dashboard\Database\ExplorationRepository $repo): void {
        $this->explorationRepo = $repo;
    }

    protected function isParentCaller(int $currentUserId, int $targetStudentId): bool {
        if ($currentUserId === $targetStudentId) {
            return false;
        }
        if (user_can($currentUserId, 'manage_options') || current_user_can('manage_options')) {
            return false;
        }
        return $this->auth->isParentOf($currentUserId, $targetStudentId) || user_can($currentUserId, 'parent');
    }

    /**
     * Get student checkpoint payload for a lesson (Pre-submission: answer keys & explanations stripped).
     */
    public function getLessonCheckpoint(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            return new WP_REST_Response(['error' => 'Lesson not found.'], 404);
        }

        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course) {
            return new WP_REST_Response(['error' => 'Course not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized for target student.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview) {
            if ($lesson->status !== 'published' || $course->status !== 'published') {
                return new WP_REST_Response(['error' => 'Forbidden: Checkpoint content is not published.'], 403);
            }

            if (!$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
                return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.'], 403);
            }
        }

        $params = $this->extractParams($request);
        $requestedScope = (isset($params['scope']) && $params['scope'] === 'chapter') ? 'chapter' : null;
        $checkpoint = $this->getCheckpointRepo()->getCheckpointByLesson($lessonId, !$allowPreview, $requestedScope);
        if (!$checkpoint) {
            return new WP_REST_Response(['error' => 'No published checkpoint found for this lesson.'], 404);
        }

        $payload = $this->getCheckpointRepo()->getStudentCheckpointPayload((int) $checkpoint['id'], $targetStudentId, null, $allowPreview);
        return new WP_REST_Response([
            'success'    => true,
            'checkpoint' => $payload,
        ], 200);
    }

    /**
     * Save in-progress answers for resume (Parent rejected, student only).
     */
    public function saveCheckpointProgress(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $checkpointId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($checkpointId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid checkpoint ID.'], 400);
        }

        $checkpoint = $this->getCheckpointRepo()->getCheckpoint($checkpointId);
        if (!$checkpoint || $checkpoint['status'] !== 'published') {
            return new WP_REST_Response(['error' => 'Checkpoint not found or not published.'], 404);
        }

        $lesson = $this->courseRepo->getLessonById((int) $checkpoint['lesson_id']);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to save progress.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'Forbidden: Checkpoint lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $params = $this->extractParams($request);
        $savedAnswers = is_array($params['saved_answers'] ?? null) ? $params['saved_answers'] : [];
        $attemptNumber = isset($params['attempt_number']) ? (int) $params['attempt_number'] : 1;

        try {
            $result = $this->getCheckpointRepo()->saveProgress($targetStudentId, $checkpointId, $savedAnswers, $attemptNumber);
            return new WP_REST_Response($result, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $isConflict = (strpos($e->getMessage(), 'conflict') !== false || strpos($e->getMessage(), 'completed') !== false);
            return new WP_REST_Response(['error' => $isConflict ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $isConflict ? 409 : 400);
        } catch (\RuntimeException $e) {
            return new WP_REST_Response(['error' => 'bad_request', 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Submit checkpoint answers for server-side evaluation.
     */
    public function submitCheckpoint(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $checkpointId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($checkpointId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid checkpoint ID.'], 400);
        }

        $checkpoint = $this->getCheckpointRepo()->getCheckpoint($checkpointId);
        if (!$checkpoint || $checkpoint['status'] !== 'published') {
            return new WP_REST_Response(['error' => 'Checkpoint not found or not published.'], 404);
        }

        $lesson = $this->courseRepo->getLessonById((int) $checkpoint['lesson_id']);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to submit checkpoint.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'Forbidden: Checkpoint lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $params = $this->extractParams($request);
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '') {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Submission requires action_id.'], 400);
        }

        $answers = is_array($params['answers'] ?? null) ? $params['answers'] : [];
        $attemptNumber = isset($params['attempt_number']) ? (int) $params['attempt_number'] : 1;
        $telemetry = is_array($params['telemetry'] ?? null) ? $params['telemetry'] : [];

        try {
            $result = $this->getCheckpointRepo()->submitAttempt(
                $targetStudentId,
                $checkpointId,
                $answers,
                $actionId,
                $attemptNumber,
                $telemetry
            );

            // REINFORCE academic loop: engagement evidence summary + idempotent mistake capture.
            // A capture failure never invalidates the already-committed submission; it is reported
            // so the client can offer a retry (POST /practice/capture).
            if (strtolower((string) $course->product_code) === 'reinforce' && !empty($result['success'])) {
                try {
                    $completed = $this->findAttempt($targetStudentId, $checkpointId, $attemptNumber);
                    $result['practice'] = $completed
                        ? $this->afterPracticeAttempt($completed, $targetStudentId)
                        : ['error' => 'attempt_not_found', 'retryable' => true];
                } catch (\Throwable $practiceEx) {
                    $result['practice'] = ['error' => 'capture_failed', 'retryable' => true, 'message' => 'Mistake capture will be retried.'];
                }
            } elseif (!empty($result['success'])) {
                // Connected Learning Loop: auto-queue missed RECONNECT checkpoint questions as active-recall flashcards
                try {
                    $completed = $this->findAttempt($targetStudentId, $checkpointId, $attemptNumber);
                    $detailed = is_array($completed['detailed_results'] ?? null) ? $completed['detailed_results'] : [];
                    $snapshotQs = is_array($completed['snapshot_data']['questions'] ?? null) ? $completed['snapshot_data']['questions'] : [];
                    $qMap = [];
                    foreach ($snapshotQs as $sq) {
                        $qMap[(int) ($sq['id'] ?? 0)] = $sq;
                    }
                    $rqRepo = function_exists('cnm_app')
                        ? cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class)
                        : new \CNM\Dashboard\Database\ReviewQueueRepository();
                    $queuedCount = 0;
                    foreach ($detailed as $dr) {
                        if (!empty($dr['is_correct'])) {
                            continue;
                        }
                        $qid = (int) ($dr['question_id'] ?? 0);
                        $qObj = $qMap[$qid] ?? [];
                        $prompt = trim(wp_strip_all_tags((string) ($qObj['question_text'] ?? ($qObj['prompt'] ?? ($dr['question_text'] ?? ($lesson->title . ' Question #' . $qid))))));
                        $note = trim(wp_strip_all_tags((string) ($qObj['explanation'] ?? ($dr['explanation'] ?? 'Review the concept explanation and re-solve independently.'))));
                        $rqRepo->autoQueueMistakeFlashcard($targetStudentId, [
                            'concept_title' => mb_substr($prompt !== '' ? $prompt : ($lesson->title . ' Mistake #' . $qid), 0, 120),
                            'subject'       => (string) ($lesson->subject ?? 'General'),
                            'chapter_link'  => (string) ($lesson->title ?? ('lesson:' . (int) $lesson->id)),
                            'recall_prompt' => $prompt,
                            'short_note'    => $note,
                            'source_key'    => 'checkpoint:' . $checkpointId . ':q' . $qid,
                            'card_type'     => 'mistake_flashcard',
                        ]);
                        $queuedCount++;
                    }
                    $result['auto_flashcards_queued'] = $queuedCount;
                } catch (\Throwable $fcEx) {
                    $result['auto_flashcards_queued'] = 0;
                }
            }
            return new WP_REST_Response($result, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $isConflict = (strpos($e->getMessage(), 'conflict') !== false || strpos($e->getMessage(), 'completed') !== false);
            return new WP_REST_Response(['error' => $isConflict ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $isConflict ? 409 : 400);
        } catch (\RuntimeException $e) {
            return new WP_REST_Response(['error' => 'bad_request', 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Start explicit retake (increments attempt_number).
     */
    public function retakeCheckpoint(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $checkpointId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($checkpointId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid checkpoint ID.'], 400);
        }

        $checkpoint = $this->getCheckpointRepo()->getCheckpoint($checkpointId);
        if (!$checkpoint || $checkpoint['status'] !== 'published') {
            return new WP_REST_Response(['error' => 'Checkpoint not found or not published.'], 404);
        }

        $lesson = $this->courseRepo->getLessonById((int) $checkpoint['lesson_id']);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to retake checkpoint.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'Forbidden: Checkpoint lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new WP_REST_Response(['error' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $params = $this->extractParams($request);
        $actionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;

        try {
            $newAttempt = $this->getCheckpointRepo()->getOrCreateAttempt($targetStudentId, $checkpointId, true, $actionId);
            return new WP_REST_Response([
                'success' => true,
                'attempt' => $this->getCheckpointRepo()->serializeAttemptForStudent($newAttempt),
            ], 200);
        } catch (\RuntimeException $e) {
            return new WP_REST_Response(['error' => 'bad_request', 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }
    /**
     * Locate a student's attempt by checkpoint and number, formatted (frozen snapshot + results decoded).
     */
    protected function findAttempt(int $studentId, int $checkpointId, int $attemptNumber): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d LIMIT 1",
            $studentId,
            $checkpointId,
            $attemptNumber
        ), ARRAY_A);
        return $row ? $this->getCheckpointRepo()->formatAttemptRow($row) : null;
    }

    /**
     * REINFORCE: after a completed practice attempt, (1) summarise independent / assisted / solution-viewed
     * evidence and (2) capture every missed or unattempted question into the Revision Queue and create its
     * later reassessment. Reuses addCheckpointMistakeToRevision (stable item identity), so retries and
     * re-submissions never create duplicate revision items or reassessments.
     */
    protected function afterPracticeAttempt(array $attempt, int $studentId): array {
        $repo = function_exists('cnm_app')
            ? cnm_app(\CNM\Dashboard\Database\PracticeLoopRepository::class)
            : new \CNM\Dashboard\Database\PracticeLoopRepository();

        $checkpointId  = (int) $attempt['checkpoint_id'];
        $attemptNumber = (int) $attempt['attempt_number'];
        $results       = is_array($attempt['detailed_results'] ?? null) ? $attempt['detailed_results'] : [];
        $snapshot      = is_array($attempt['snapshot_data'] ?? null) ? $attempt['snapshot_data'] : [];
        $version       = (int) ($snapshot['checkpoint_version'] ?? $attempt['checkpoint_version'] ?? 1);

        $snapshotQuestions = [];
        foreach (($snapshot['questions'] ?? []) as $sq) {
            $snapshotQuestions[(int) $sq['id']] = $sq;
        }

        $dueDate = wp_date('Y-m-d', current_time('timestamp') + DAY_IN_SECONDS);
        $capture = ['missed' => 0, 'newly_added' => 0, 'already_in_revision' => 0, 'failed' => 0, 'reassessments' => []];

        foreach ($results as $res) {
            if (!empty($res['is_correct'])) {
                continue;
            }
            $qid = (int) ($res['question_id'] ?? 0);
            if ($qid <= 0) {
                continue;
            }
            $capture['missed']++;

            $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision');
            $req->set_param('attempt_id', (int) $attempt['id']);
            $req->set_param('question_id', $qid);
            $req->set_param('student_id', $studentId);
            $resp = $this->addCheckpointMistakeToRevision($req);
            $data = $resp->get_data();

            if ($resp->get_status() !== 200 || empty($data['success'])) {
                $capture['failed']++;
                continue;
            }
            if (!empty($data['already_linked'])) {
                $capture['already_in_revision']++;
            } else {
                $capture['newly_added']++;
            }

            $uid = $data['review_item']['item_uid'] ?? null;
            $r = $repo->ensureReassessment(
                $studentId,
                $checkpointId,
                (int) $attempt['lesson_id'],
                $qid,
                $version,
                (int) $attempt['id'],
                $uid ? (string) $uid : null,
                $snapshotQuestions[$qid] ?? [],
                $dueDate
            );
            $capture['reassessments'][] = [
                'question_id'     => $qid,
                'reassessment_id' => (int) $r['reassessment']['id'],
                'created'         => (bool) $r['created'],
                'due_date'        => (string) $r['reassessment']['due_date'],
                'status'          => (string) $r['reassessment']['status'],
            ];
        }

        return [
            'summary'  => $repo->buildSummary($studentId, $checkpointId, $attemptNumber, $results),
            'capture'  => $capture,
            'retryable' => $capture['failed'] > 0,
        ];
    }

    /**
     * Add a missed checkpoint question to the student's Revision Queue.
     * Enforces:
     * 1. Owned completed attempt: rejects pre-submission, foreign-student, and parent-write callers.
     * 2. Current course entitlement: rejects unentitled callers.
     * 3. Question eligibility: rejects correctly answered questions; reads prompt/explanation/taxonomy
     *    strictly from the attempt's frozen snapshot.
     * 4. Stable student/checkpoint/question-version identity: ensures questions in the same topic remain distinct.
     * 5. Retry-safe atomic coordination: named lock, transactional write, and ledger coordination.
     */
    public function addCheckpointMistakeToRevision(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new \WP_REST_Response(['error' => 'unauthorized', 'message' => 'Unauthorized: Login required.'], 401);
        }

        // 1. Caller role authorization: reject parent-write callers
        if (user_can($userId, 'parent')) {
            return new \WP_REST_Response(['error' => 'forbidden', 'message' => 'Parents have read-only access and cannot modify student revision queues.'], 403);
        }

        $params = $this->extractParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $userId);

        // Reject foreign students (students modifying other students' revision queues)
        if ($userId !== $targetStudentId && !user_can($userId, 'manage_options')) {
            return new \WP_REST_Response(['error' => 'forbidden', 'message' => 'Forbidden: Cannot modify revision queue for another student.'], 403);
        }

        $attemptId    = (int) ($params['attempt_id'] ?? $request->get_param('attempt_id') ?? 0);
        $checkpointId = (int) ($params['checkpoint_id'] ?? $request->get_param('checkpoint_id') ?? 0);
        $attemptNum   = (int) ($params['attempt_number'] ?? $request->get_param('attempt_number') ?? 0);
        $questionId   = (int) ($params['question_id'] ?? $request->get_param('question_id') ?? 0);

        if ($questionId <= 0) {
            return new \WP_REST_Response(['error' => 'validation_error', 'message' => 'question_id is required.'], 400);
        }

        global $wpdb;
        $tableAttempts = $wpdb->prefix . 'cnm_checkpoint_attempts';

        // 2. Locate the specific attempt
        $attempt = null;
        if ($attemptId > 0) {
            $attempt = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableAttempts} WHERE id = %d LIMIT 1",
                $attemptId
            ), ARRAY_A);
        } elseif ($checkpointId > 0 && $attemptNum > 0) {
            $attempt = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableAttempts} WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d LIMIT 1",
                $targetStudentId,
                $checkpointId,
                $attemptNum
            ), ARRAY_A);
        } elseif ($checkpointId > 0) {
            $attempt = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$tableAttempts} WHERE student_id = %d AND checkpoint_id = %d ORDER BY attempt_number DESC, id DESC LIMIT 1",
                $targetStudentId,
                $checkpointId
            ), ARRAY_A);
        }

        if (!$attempt) {
            return new \WP_REST_Response(['error' => 'not_found', 'message' => 'Checkpoint attempt not found.'], 404);
        }

        // Verify attempt ownership: reject foreign student attempt
        if ((int) $attempt['student_id'] !== $targetStudentId) {
            return new \WP_REST_Response(['error' => 'forbidden', 'message' => 'Forbidden: Attempt belongs to a different student.'], 403);
        }

        // Reject pre-submission calls: attempt must be completed
        if ($attempt['status'] !== 'completed') {
            return new \WP_REST_Response(['error' => 'pre_submission_denied', 'message' => 'Pre-submission revision denied: Attempt must be completed before adding mistakes to revision.'], 400);
        }

        // 3. Current course entitlement verification
        $checkpointId = (int) $attempt['checkpoint_id'];
        $checkpoint = $this->getCheckpointRepo()->getCheckpoint($checkpointId);
        if (!$checkpoint || $checkpoint['status'] !== 'published') {
            return new \WP_REST_Response(['error' => 'not_found', 'message' => 'Checkpoint not found or not published.'], 404);
        }

        $lesson = $this->courseRepo->getLessonById((int) $checkpoint['lesson_id']);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new \WP_REST_Response(['error' => 'not_found', 'message' => 'Associated course lesson not found.'], 404);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            return new \WP_REST_Response(['error' => 'forbidden', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        // 4. Question eligibility from frozen results and snapshot
        $formattedAttempt = $this->getCheckpointRepo()->formatAttemptRow($attempt);
        $detailedResults = $formattedAttempt['detailed_results'] ?? [];
        $questionResult = null;
        foreach ($detailedResults as $res) {
            if ((int) ($res['question_id'] ?? 0) === $questionId) {
                $questionResult = $res;
                break;
            }
        }

        if (!$questionResult) {
            return new \WP_REST_Response(['error' => 'not_found', 'message' => 'Question not found in attempt results.'], 404);
        }

        // Ineligible if question was answered correctly
        if (!empty($questionResult['is_correct'])) {
            return new \WP_REST_Response(['error' => 'ineligible', 'message' => 'Ineligible: Only missed or incorrect questions can be added to the revision queue.'], 400);
        }

        // Read question, prompt, explanation, and taxonomy strictly from frozen snapshot
        $snapshot = $formattedAttempt['snapshot_data'] ?? [];
        $snapshotQuestions = $snapshot['questions'] ?? [];
        $snapshotQuestion = null;
        foreach ($snapshotQuestions as $sq) {
            if ((int) ($sq['id'] ?? 0) === $questionId) {
                $snapshotQuestion = $sq;
                break;
            }
        }

        $prompt = $snapshotQuestion ? trim((string) ($snapshotQuestion['question_text'] ?? '')) : trim((string) ($questionResult['question_text'] ?? ''));
        $explanation = $snapshotQuestion ? trim((string) ($snapshotQuestion['explanation'] ?? '')) : trim((string) ($questionResult['explanation'] ?? ''));
        $subjectId = $snapshotQuestion ? ($snapshotQuestion['subject_id'] ?? null) : ($questionResult['subject_id'] ?? null);
        $topicId = $snapshotQuestion ? ($snapshotQuestion['topic_id'] ?? null) : ($questionResult['topic_id'] ?? null);
        $subTopicId = $snapshotQuestion ? ($snapshotQuestion['sub_topic_id'] ?? null) : ($questionResult['sub_topic_id'] ?? null);
        $version = (int) ($snapshot['checkpoint_version'] ?? $attempt['checkpoint_version'] ?? $checkpoint['version'] ?? 1);

        $tax = $this->courseRepo->resolveAcademicTaxonomy(
            $subTopicId ? (int) $subTopicId : null,
            $topicId ? (int) $topicId : null,
            $subjectId ? (int) $subjectId : null
        );

        $conceptTitle = $tax['topic_name'] ?? ($tax['sub_topic_name'] ?? ($checkpoint['title'] . ' - Question #' . $questionId));
        $subjectName  = $tax['subject_name'] ?? 'Physics';
        $resolvedTopicId = $tax['topic_id'] ?? ($topicId ? (int) $topicId : null);
        $chapterLink  = site_url("/dashboard/courses/lesson/{$checkpoint['lesson_id']}");
        $shortNote    = "Mistake from Checkpoint: " . ($checkpoint['title'] ?? 'Checkpoint');
        if (!empty($explanation)) {
            $shortNote .= "\nExplanation: " . $explanation;
        }

        // 5. Stable identity scoped by student, checkpoint, question ID, and version
        // Distinct for different questions in the same topic/lesson
        $itemUid = "rq_chk_{$targetStudentId}_{$checkpointId}_q{$questionId}_v{$version}";
        if (strlen($itemUid) > 64) {
            $itemUid = substr($itemUid, 0, 64);
        }

        /** @var \CNM\Dashboard\Database\ReviewQueueRepository $reviewRepo */
        $reviewRepo = function_exists('cnm_app') 
            ? cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class) 
            : \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\ReviewQueueRepository::class);

        // 6. Named Lock & Atomic Transaction Coordination
        $lockName = "cnm_rq_{$targetStudentId}_{$checkpointId}_{$questionId}";
        $lockAcquired = (int) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));
        if ($lockAcquired !== 1) {
            return new \WP_REST_Response(['error' => 'busy', 'message' => 'Revision queue is busy. Please retry.'], 409);
        }

        \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
        try {
            $itemsTable = $wpdb->prefix . 'cnm_review_items';
            $existingItem = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$itemsTable} WHERE student_id = %d AND item_uid = %s LIMIT 1 FOR UPDATE",
                $targetStudentId,
                $itemUid
            ), ARRAY_A);

            if ($existingItem) {
                // If archived, unarchive and reschedule for tomorrow
                if (!empty($existingItem['is_archived'])) {
                    $reviewRepo->archiveItem($itemUid, $targetStudentId, false);
                    $tz = $reviewRepo->getTimezone();
                    $tomorrowStr = (new \DateTimeImmutable('now', $tz))->modify('+1 day')->format('Y-m-d');
                    $reviewRepo->updateItem($itemUid, $targetStudentId, [
                        'next_review_date' => $tomorrowStr,
                    ], (int) $existingItem['version']);
                    $existingItem = $reviewRepo->getItemByUid($itemUid, $targetStudentId);
                }

                \CNM\Dashboard\Services\RuntimeEngine::commit();
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));

                return new \WP_REST_Response([
                    'success'        => true,
                    'already_linked' => true,
                    'message'        => 'Concept is already in your Revision Queue for active recall.',
                    'review_item'    => $existingItem,
                ], 200);
            }

            // Create new review item using stable item_uid
            $createdItem = $reviewRepo->createItem($targetStudentId, [
                'item_uid'            => $itemUid,
                'concept_title'       => $conceptTitle,
                'subject'             => $subjectName,
                'curriculum_topic_id' => $resolvedTopicId,
                'chapter_link'        => $chapterLink,
                'recall_prompt'       => $prompt,
                'short_note'          => $shortNote,
                'card_type'           => 'mistake_flashcard',
            ]);

            // Record into Learning Ledger atomically
            $correlationId = $itemUid;
            $ledgerRepo = $this->resolveLedgerRepository();

            if (!$ledgerRepo) {
                throw new \RuntimeException("Learning ledger repository dependency is unavailable.");
            }

            $now = current_time('mysql');
            $ledgerRes = $ledgerRepo->recordEvent([
                'student_id'     => $targetStudentId,
                'event_type'     => 'REVISION_ITEM_ADDED',
                'event_version'  => 1,
                'correlation_id' => $correlationId,
                'category'       => 'academic',
                'importance'     => 'medium',
                'title'          => "Added to Revision: " . $conceptTitle,
                'subtitle'       => "Queued for spaced active recall in {$subjectName}.",
                'score'          => 0,
                'xp_earned'      => 0,
                'visibility'     => \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_ALL,
                'payload_json'   => json_encode([
                    'checkpoint_id'   => $checkpointId,
                    'question_id'     => $questionId,
                    'attempt_number'  => (int) $attempt['attempt_number'],
                    'concept_title'   => $conceptTitle,
                    'subject_name'    => $subjectName,
                    'topic_name'      => $conceptTitle,
                    'lesson_id'       => (int) $checkpoint['lesson_id'],
                    'review_item_uid' => $itemUid,
                ]),
                'occurred_at'    => $now,
            ]);

            if ($ledgerRes === false || empty($ledgerRes)) {
                throw new \RuntimeException("Failed to record revision event in learning ledger.");
            }

            \CNM\Dashboard\Services\RuntimeEngine::commit();
            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));

            return new \WP_REST_Response([
                'success'        => true,
                'already_linked' => false,
                'message'        => 'Question concept added to your Revision Queue.',
                'review_item'    => $createdItem,
            ], 200);

        } catch (\Throwable $e) {
            \CNM\Dashboard\Services\RuntimeEngine::rollback();
            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Enrich a list of bookmarks with honest source availability/revision status against current lesson resources.
     */
    public function enrichBookmarksWithSourceStatus(array $bookmarks, int $lessonId, ?array $lesson = null, bool $allowPreview = false): array {
        if (empty($bookmarks)) {
            return [];
        }
        $supplements = null;
        if (is_array($lesson) && (array_key_exists('visuals', $lesson) || array_key_exists('formula_chart', $lesson) || array_key_exists('handbook', $lesson))) {
            $supplements = [
                'visuals'              => $lesson['visuals'] ?? [],
                'unavailable_visuals'  => $lesson['unavailable_visuals'] ?? [],
                'visuals_status'       => $lesson['visuals_status'] ?? 'none',
                'formula_chart'        => $lesson['formula_chart'] ?? null,
                'formula_chart_status' => $lesson['formula_chart_status'] ?? 'none',
                'handbook'             => $lesson['handbook'] ?? null,
                'handbook_status'      => $lesson['handbook_status'] ?? 'none',
            ];
        } else {
            try {
                $meta = $this->courseRepo->getLessonMeta($lessonId);
                $rawVisuals = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
                $validVisuals = $this->courseRepo->getValidatedLessonVisuals($lessonId, $meta, $allowPreview);
                $unavailVisuals = $this->courseRepo->getUnavailableLessonVisuals($lessonId, $meta);
                $rawFormulaChart = isset($meta['formula_chart']) && is_array($meta['formula_chart']) ? $meta['formula_chart'] : null;
                $fcFormulas = $rawFormulaChart ? ($rawFormulaChart['formulas'] ?? ($rawFormulaChart['entries'] ?? [])) : [];
                $formulaChart = ($rawFormulaChart && !empty($fcFormulas) && empty($rawFormulaChart['unavailable'])) ? $rawFormulaChart : null;
                $rawHandbook = isset($meta['handbook']) && is_array($meta['handbook']) ? $meta['handbook'] : null;
                $hbSections = ($rawHandbook && !empty($rawHandbook['sections']) && is_array($rawHandbook['sections'])) ? $rawHandbook['sections'] : [];
                $handbook = $this->courseRepo->buildLessonHandbookPayload($lessonId, $meta, false, $allowPreview);
                $supplements = [
                    'visuals'              => $validVisuals,
                    'unavailable_visuals'  => $unavailVisuals,
                    'visuals_status'       => empty($rawVisuals) ? 'none' : (!empty($validVisuals) ? 'ok' : 'unavailable'),
                    'formula_chart'        => $formulaChart,
                    'formula_chart_status' => !$rawFormulaChart ? 'none' : (!empty($formulaChart) ? 'ok' : 'unavailable'),
                    'handbook'             => $handbook,
                    'handbook_status'      => !empty($hbSections) ? 'ok' : ($rawHandbook !== null ? 'unavailable' : 'none'),
                ];
            } catch (\Throwable $e) {
                $supplements = null;
            }
        }
        $lessonObj = null;
        $courseObj = null;
        try {
            $lessonObj = $this->courseRepo->getLessonById($lessonId);
            if ($lessonObj) {
                $courseObj = $this->courseRepo->getCourseById((int) $lessonObj->course_id);
            }
        } catch (\Throwable $e) {
            $lessonObj = null;
            $courseObj = null;
        }

        $lessonOrCourseUnpublished = !$allowPreview && (
            !$lessonObj
            || !$courseObj
            || (string) ($lessonObj->status ?? '') !== 'published'
            || (string) ($courseObj->status ?? '') !== 'published'
        );

        $mediaAvailable = false;
        if (is_array($lesson) && array_key_exists('media_available', $lesson)) {
            $mediaAvailable = !empty($lesson['media_available']);
        } elseif ($lessonObj) {
            $mediaRef = !empty($lessonObj->media_reference) ? (string) $lessonObj->media_reference : '';
            $mediaAvailable = ($mediaRef !== '' && $this->courseRepo->checkMediaFileExists($mediaRef));
        }

        $effectiveDuration = 0;
        if (is_array($lesson) && !empty($lesson['verified_media_duration_seconds'])) {
            $effectiveDuration = (int) $lesson['verified_media_duration_seconds'];
        } elseif ($lessonObj) {
            $durInfo = $this->courseRepo->resolveAuthoritativeLessonDuration($lessonObj);
            $effectiveDuration = (int) ($durInfo['effective_duration'] ?? 0) > 0
                ? (int) $durInfo['effective_duration']
                : (int) ($lessonObj->duration_seconds ?? 0);
        }

        $enriched = [];
        foreach ($bookmarks as $bm) {
            if (!is_array($bm)) {
                continue;
            }
            $enriched[] = $this->enrichSingleBookmarkWithContext($bm, $supplements, $mediaAvailable, $effectiveDuration, $lessonOrCourseUnpublished);
        }
        return $enriched;
    }

    /**
     * Enrich a single bookmark row with current source availability/revision state.
     */
    public function enrichBookmarkWithSourceStatus(array $bookmark, int $lessonId, ?array $lesson = null, bool $allowPreview = false): array {
        $list = $this->enrichBookmarksWithSourceStatus([$bookmark], $lessonId, $lesson, $allowPreview);
        return $list[0] ?? $bookmark;
    }

    /**
     * Internal helper computing source_status ('available', 'revised', 'removed', 'unavailable')
     * and source_status_message without mutating or deleting the student's saved reference.
     */
    private function enrichSingleBookmarkWithContext(
        array $bm,
        ?array $supplements,
        bool $mediaAvailable,
        int $effectiveDuration,
        bool $lessonOrCourseUnpublished = false
    ): array {
        $refType = \CNM\Dashboard\Database\LessonBookmarkRepository::normalizeReferenceType((string) ($bm['reference_type'] ?? 'video_moment'));
        $sourceId = trim((string) ($bm['source_id'] ?? ''));
        $sourceCtx = isset($bm['source_context']) && is_array($bm['source_context']) ? $bm['source_context'] : [];
        $capturedTitle = trim((string) ($bm['source_title'] ?? ($sourceCtx['source_title'] ?? '')));

        $bm['reference_type'] = $refType;
        $bm['source_title'] = $capturedTitle;
        if ($sourceId === '') {
            $sourceId = 'video_' . max(0, (int) ($bm['timestamp_seconds'] ?? 0));
            $bm['source_id'] = $sourceId;
        }

        if ($lessonOrCourseUnpublished) {
            $bm['source_status'] = 'unavailable';
            $bm['source_status_message'] = 'This lesson is currently unavailable. Your saved reference is preserved.';
            $bm['current_source_title'] = $capturedTitle;
            return $bm;
        }

        $status = 'available';
        $message = '';
        $currentSourceTitle = $capturedTitle;

        if ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_VIDEO_MOMENT) {
            $ts = max(0, (int) ($bm['timestamp_seconds'] ?? 0));
            if (!$mediaAvailable) {
                $status = 'unavailable';
                $message = 'Lesson video is currently unavailable. Your saved moment is preserved.';
            } elseif ($effectiveDuration > 0 && $ts > $effectiveDuration) {
                $status = 'revised';
                $message = 'Lesson video duration was revised; opening will clamp to the end of the current video.';
            }
        } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_CONCEPT_VISUAL) {
            $visuals = is_array($supplements['visuals'] ?? null) ? $supplements['visuals'] : [];
            $unavailVisuals = is_array($supplements['unavailable_visuals'] ?? null) ? $supplements['unavailable_visuals'] : [];
            $visStatus = (string) ($supplements['visuals_status'] ?? 'none');

            $matchedVis = null;
            foreach ($visuals as $vIdx => $v) {
                $vId = (string) ($v['id'] ?? ('vis_' . $vIdx));
                if ($vId === $sourceId) {
                    $matchedVis = $v;
                    break;
                }
            }
            $matchedUnavail = false;
            foreach ($unavailVisuals as $uvIdx => $uv) {
                $uvId = (string) ($uv['id'] ?? ('vis_unavail_' . $uvIdx));
                if ($uvId === $sourceId) {
                    $matchedUnavail = true;
                    break;
                }
            }

            if ($matchedVis !== null) {
                $liveTitle = trim((string) ($matchedVis['title'] ?? ''));
                $currentSourceTitle = $liveTitle !== '' ? $liveTitle : $capturedTitle;
                if ($capturedTitle !== '' && $liveTitle !== '' && $capturedTitle !== $liveTitle) {
                    $status = 'revised';
                    $message = 'Concept visual title was updated to "' . $liveTitle . '".';
                }
            } elseif ($matchedUnavail || $visStatus === 'unavailable') {
                $status = 'unavailable';
                $message = 'This concept visual is currently unavailable. Your saved reference is preserved.';
            } else {
                $status = 'removed';
                $message = 'This concept visual was removed or unpublished from the lesson. Your saved reference is preserved.';
            }
        } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_FORMULA_RESOURCE) {
            $fc = is_array($supplements['formula_chart'] ?? null) ? $supplements['formula_chart'] : null;
            $fcStatus = (string) ($supplements['formula_chart_status'] ?? 'none');
            $entries = ($fc && is_array($fc['entries'] ?? null)) ? $fc['entries'] : [];

            if ($fcStatus === 'unavailable') {
                $status = 'unavailable';
                $message = 'Formula reference is currently unavailable. Your saved reference is preserved.';
            } elseif (empty($entries)) {
                $status = 'removed';
                $message = 'The formula reference for this lesson is no longer published. Your saved reference is preserved.';
            } elseif ($sourceId === 'formula_chart') {
                $liveTitle = trim((string) ($fc['title'] ?? 'Formula Chart'));
                $currentSourceTitle = $liveTitle;
                if ($capturedTitle !== '' && $liveTitle !== '' && $capturedTitle !== $liveTitle) {
                    $status = 'revised';
                    $message = 'Formula chart title was updated to "' . $liveTitle . '".';
                }
            } else {
                $matchedEntry = null;
                foreach ($entries as $fIdx => $fEntry) {
                    $fName = trim((string) ($fEntry['name'] ?? ('Relation ' . ($fIdx + 1))));
                    $candidateIds = array_filter([
                        (string) ($fEntry['id'] ?? ''),
                        'formula_' . sanitize_key($fName),
                        'formula_' . $fIdx,
                    ]);
                    if (in_array($sourceId, $candidateIds, true)) {
                        $matchedEntry = $fEntry;
                        break;
                    }
                }
                if ($matchedEntry === null) {
                    $status = 'removed';
                    $message = 'This formula entry is no longer in the published formula reference. Your saved reference is preserved.';
                } else {
                    $liveName = trim((string) ($matchedEntry['name'] ?? ''));
                    $liveExpr = trim((string) ($matchedEntry['expression'] ?? ''));
                    $capturedExpr = trim((string) ($sourceCtx['expression'] ?? ''));
                    $currentSourceTitle = $liveName !== '' ? $liveName : $capturedTitle;
                    if (
                        ($capturedTitle !== '' && $liveName !== '' && $capturedTitle !== $liveName) ||
                        ($capturedExpr !== '' && $liveExpr !== '' && $capturedExpr !== $liveExpr)
                    ) {
                        $status = 'revised';
                        $message = 'Formula entry was updated since you saved this reference.';
                    }
                }
            }
        } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_HANDBOOK_SECTION) {
            $hb = is_array($supplements['handbook'] ?? null) ? $supplements['handbook'] : null;
            $hbStatus = (string) ($supplements['handbook_status'] ?? 'none');
            $sections = ($hb && is_array($hb['sections'] ?? null)) ? $hb['sections'] : [];

            if ($hbStatus === 'unavailable') {
                $status = 'unavailable';
                $message = 'Concept Handbook is currently unavailable. Your saved reference is preserved.';
            } elseif (empty($sections)) {
                $status = 'removed';
                $message = 'The Concept Handbook for this lesson is no longer published. Your saved reference is preserved.';
            } else {
                $matchedSec = null;
                foreach ($sections as $sIdx => $sec) {
                    $secId = (string) ($sec['id'] ?? ('sec_' . ($sIdx + 1)));
                    if ($secId === $sourceId) {
                        $matchedSec = $sec;
                        break;
                    }
                }
                if ($matchedSec === null) {
                    $status = 'removed';
                    $message = 'This handbook section was removed or unpublished. Your saved reference is preserved.';
                } else {
                    $liveSecTitle = trim((string) ($matchedSec['title'] ?? ''));
                    $currentSourceTitle = $liveSecTitle !== '' ? $liveSecTitle : $capturedTitle;
                    if ($capturedTitle !== '' && $liveSecTitle !== '' && $capturedTitle !== $liveSecTitle) {
                        $status = 'revised';
                        $message = 'Handbook section heading was updated to "' . $liveSecTitle . '".';
                    }
                }
            }
        }

        $bm['source_status'] = $status;
        $bm['source_status_message'] = $message;
        $bm['current_source_title'] = $currentSourceTitle;
        return $bm;
    }

    /**
     * Get all bookmarks for a lesson.
     */
    public function getBookmarks(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized for target student.'], 403);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin) {
            if ($lesson->status !== 'published' || $course->status !== 'published') {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            if (!$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
                return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
            }
        }

        try {
            $rawBookmarks = $this->getBookmarkRepo()->getBookmarksForLesson($targetStudentId, $lessonId);
            $bookmarks = $this->enrichBookmarksWithSourceStatus($rawBookmarks, $lessonId, null, $isAdmin && $this->isAdminPreviewRequested($request));
            if ($this->isParentCaller($userId, $targetStudentId)) {
                foreach ($bookmarks as &$bmItem) {
                    if (!empty($bmItem['note'])) {
                        $bmItem['note'] = '[Private to student]';
                    }
                }
                unset($bmItem);
            }
            return new WP_REST_Response([
                'success'    => true,
                'lesson_id'  => $lessonId,
                'student_id' => $targetStudentId,
                'bookmarks'  => $bookmarks,
            ], 200);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('bm_get_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Bookmark Fetch Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while retrieving bookmarks. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Save a bookmark/moment or lesson resource reference (idempotent, student write-only).
     */
    public function saveBookmark(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        // Writing bookmarks requires write permission (parents cannot write bookmarks for students)
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to save bookmarks.'], 403);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin) {
            if ($lesson->status !== 'published' || $course->status !== 'published') {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            if (!$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
                return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
            }
        }

        $rawRefType = isset($params['reference_type']) ? strtolower(trim((string) $params['reference_type'])) : 'video_moment';
        $supportedAliases = [
            'video_moment', 'video_timestamp', 'moment',
            'concept_visual', 'visual', 'visuals',
            'formula_resource', 'formula_chart', 'formula', 'formulas',
            'handbook_section', 'handbook',
        ];
        if ($rawRefType !== '' && !in_array($rawRefType, $supportedAliases, true)) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Unsupported reference_type.'], 400);
        }
        $canonicalRefType = \CNM\Dashboard\Database\LessonBookmarkRepository::normalizeReferenceType($rawRefType);

        $timestamp = isset($params['timestamp_seconds']) ? (int) $params['timestamp_seconds'] : -1;
        if ($canonicalRefType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_VIDEO_MOMENT) {
            if ($timestamp < 0) {
                return new WP_REST_Response(['error' => 'Invalid or missing timestamp_seconds.'], 400);
            }
        } else {
            if ($timestamp < 0) {
                $timestamp = 0;
            }
        }

        $sourceId = isset($params['source_id']) ? sanitize_text_field(trim((string) $params['source_id'])) : '';
        if ($canonicalRefType !== \CNM\Dashboard\Database\LessonBookmarkRepository::REF_VIDEO_MOMENT && $sourceId === '') {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'A stable source_id is required when saving a resource or handbook section reference.'], 400);
        }
        if ($sourceId === '') {
            $sourceId = 'video_' . max(0, $timestamp);
        }

        $title = isset($params['title']) ? sanitize_text_field((string) $params['title']) : '';
        $personalNote = isset($params['note']) ? sanitize_textarea_field((string) $params['note']) : null;
        $actionId = isset($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;
        $sourceTitle = isset($params['source_title']) ? sanitize_text_field(trim((string) $params['source_title'])) : '';
        $rawSourceCtx = $params['source_context'] ?? [];
        if (is_array($rawSourceCtx)) {
            $sourceContext = \CNM\Dashboard\Database\LessonBookmarkRepository::sanitizeSourceContext($rawSourceCtx);
        } elseif (is_string($rawSourceCtx) && trim($rawSourceCtx) !== '') {
            $sourceContext = ['summary' => sanitize_text_field(trim($rawSourceCtx))];
        } else {
            $sourceContext = [];
        }
        if ($sourceTitle !== '' && empty($sourceContext['source_title'])) {
            $sourceContext['source_title'] = $sourceTitle;
        }

        $defaultVideoSourceId = 'video_' . max(0, $timestamp);
        $noteForRepo = $personalNote;
        if (
            $canonicalRefType !== \CNM\Dashboard\Database\LessonBookmarkRepository::REF_VIDEO_MOMENT ||
            !empty($sourceContext) ||
            ($sourceId !== '' && $sourceId !== $defaultVideoSourceId)
        ) {
            $noteForRepo = \CNM\Dashboard\Database\LessonBookmarkRepository::packReferenceNote(
                $canonicalRefType,
                $sourceId,
                $timestamp,
                $personalNote,
                $sourceContext
            );
        }

        try {
            $bookmark = $this->getBookmarkRepo()->createBookmark(
                $targetStudentId,
                $lessonId,
                $timestamp,
                $title,
                $noteForRepo,
                $actionId,
                (int) $lesson->course_id
            );
            $isAlreadySaved = !empty($bookmark['already_saved']);
            $enrichedBookmark = $this->enrichBookmarkWithSourceStatus($bookmark, $lessonId, null, $isAdmin && $this->isAdminPreviewRequested($request));
            $enrichedBookmark['already_saved'] = $isAlreadySaved;
            return new WP_REST_Response([
                'success'       => true,
                'already_saved' => $isAlreadySaved,
                'bookmark'      => $enrichedBookmark,
            ], $isAlreadySaved ? 200 : 201);
        } catch (\CNM\Dashboard\Exceptions\ActionConflictException $e) {
            return new WP_REST_Response([
                'error'    => 'action_conflict',
                'message'  => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('bm_save_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Bookmark Save Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while saving the bookmark. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Delete a student-owned bookmark.
     */
    public function deleteBookmark(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        $bookmarkId = (int) ($params['bookmarkId'] ?? $request->get_param('bookmarkId'));
        if ($lessonId <= 0 || $bookmarkId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson or bookmark ID.'], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to delete bookmarks.'], 403);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $existing = $this->getBookmarkRepo()->getBookmark($targetStudentId, $bookmarkId);
        if (!$existing || (int) $existing['lesson_id'] !== $lessonId) {
            if (!$isAdmin && ($lesson->status !== 'published' || $course->status !== 'published')) {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            return new WP_REST_Response(['error' => 'Bookmark not found or does not belong to this lesson.'], 404);
        }

        try {
            $deleted = $this->getBookmarkRepo()->deleteBookmark($targetStudentId, $bookmarkId);
            return new WP_REST_Response([
                'success'     => $deleted,
                'bookmark_id' => $bookmarkId,
            ], $deleted ? 200 : 500);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('bm_del_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Bookmark Delete Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while deleting the bookmark. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Update a student-owned bookmark personal label/note.
     * Edits only the student's personal bookmark record; never modifies lesson titles or academic records.
     */
    public function updateBookmark(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        $bookmarkId = (int) ($params['bookmarkId'] ?? $request->get_param('bookmarkId'));
        if ($lessonId <= 0 || $bookmarkId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson or bookmark ID.'], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to update bookmarks.'], 403);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $existing = $this->getBookmarkRepo()->getBookmark($targetStudentId, $bookmarkId);
        if (!$existing || (int) $existing['lesson_id'] !== $lessonId) {
            if (!$isAdmin && ($lesson->status !== 'published' || $course->status !== 'published')) {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            return new WP_REST_Response(['error' => 'Bookmark not found or does not belong to this lesson.'], 404);
        }

        $title = sanitize_text_field((string) ($params['title'] ?? ''));
        if ($title === '') {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Bookmark label cannot be empty.'], 400);
        }
        $note = array_key_exists('note', $params) ? sanitize_textarea_field((string) $params['note']) : null;

        try {
            $updated = $this->getBookmarkRepo()->updateBookmark($targetStudentId, $bookmarkId, $title, $note);
            if (!$updated) {
                return new WP_REST_Response(['error' => 'server_error', 'message' => 'Failed to update bookmark.'], 500);
            }
            $enriched = $this->enrichBookmarkWithSourceStatus($updated, $lessonId, null, $isAdmin && $this->isAdminPreviewRequested($request));
            return new WP_REST_Response([
                'success'  => true,
                'bookmark' => $enriched,
            ], 200);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('bm_upd_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Bookmark Update Error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while updating the bookmark. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Web Page Route: Stream protected WebVTT captions (.vtt) for a lesson.
     */
    public function streamLessonCaptionsWeb(array $params = []): void {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }

        $lessonId = (int) ($params['id'] ?? 0);
        try {
            $lesson = $lessonId > 0 ? $this->courseRepo->getLessonById($lessonId) : null;
            $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        } catch (\Throwable $e) {
            wp_die('Captions are temporarily unavailable due to a service error.', 'Service Unavailable', ['response' => 503]);
        }
        if (!$lesson || !$course) {
            wp_die('Lesson or course not found.', 'Not Found', ['response' => 404]);
        }

        $targetStudentId = $this->resolveWebTargetStudentId($userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            wp_die('Forbidden: Caller not authorized for target student.', 'Access Denied', ['response' => 403]);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        $allowPreview = $this->isAdminPreviewRequested();

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            if (!$allowPreview) {
                wp_die('Captions unavailable or in draft.', 'Access Denied', ['response' => 403]);
            }
        }
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            wp_die('Active product entitlement required.', 'Access Denied', ['response' => 403]);
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        if (empty($meta['captions_filename'])) {
            wp_die('No captions attached to this lesson.', 'Not Found', ['response' => 404]);
        }

        $filePath = $this->courseRepo->getProtectedResourcesBaseDir() . '/captions/' . basename((string) $meta['captions_filename']);
        if (!file_exists($filePath) || !is_readable($filePath) || filesize($filePath) <= 0) {
            wp_die('Captions file is currently unavailable.', 'Not Found', ['response' => 404]);
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/vtt; charset=UTF-8');
        header('Content-Length: ' . (string) filesize($filePath));
        header('Cache-Control: private, no-store, must-revalidate');
        header('X-Content-Type-Options: nosniff');

        readfile($filePath);
        exit;
    }

    /**
     * Web Page Route: Stream protected Concept Visual / Diagram for a lesson.
     */
    public function streamLessonVisualWeb(array $params = []): void {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }

        $lessonId = (int) ($params['id'] ?? 0);
        $visualId = (string) ($params['visualId'] ?? '');
        try {
            $lesson = $lessonId > 0 ? $this->courseRepo->getLessonById($lessonId) : null;
            $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        } catch (\Throwable $e) {
            wp_die('Visual resource is temporarily unavailable due to a service error.', 'Service Unavailable', ['response' => 503]);
        }
        if (!$lesson || !$course || $visualId === '') {
            wp_die('Visual resource not found.', 'Not Found', ['response' => 404]);
        }

        $targetStudentId = $this->resolveWebTargetStudentId($userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            wp_die('Forbidden: Caller not authorized for target student.', 'Access Denied', ['response' => 403]);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        $allowPreview = $this->isAdminPreviewRequested();

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            if (!$allowPreview) {
                wp_die('Visual resource is unavailable or in draft.', 'Access Denied', ['response' => 403]);
            }
        }
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, $course->product_code)) {
            wp_die('Active product entitlement required.', 'Access Denied', ['response' => 403]);
        }

        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $visuals = isset($meta['visuals']) && is_array($meta['visuals']) ? $meta['visuals'] : [];
        $matched = null;
        foreach ($visuals as $vis) {
            if (($vis['id'] ?? '') === $visualId) {
                $matched = $vis;
                break;
            }
        }

        if (!$matched || empty($matched['filename'])) {
            wp_die('Visual resource not attached to this lesson.', 'Not Found', ['response' => 404]);
        }

        $cleanName = basename((string) $matched['filename']);
        $filePath = $this->courseRepo->getProtectedResourcesBaseDir() . '/visuals/' . $cleanName;
        if (!file_exists($filePath) || !is_readable($filePath) || filesize($filePath) <= 0) {
            wp_die('Visual file is currently unavailable.', 'Not Found', ['response' => 404]);
        }

        $mime = !empty($matched['mime']) ? (string) $matched['mime'] : 'image/svg+xml';
        $ext = strtolower((string) pathinfo($cleanName, PATHINFO_EXTENSION));
        $svgBody = null;
        if ($ext === 'svg' || stripos($mime, 'svg') !== false) {
            $rawSvg = (string) @file_get_contents($filePath);
            $svgBody = $this->courseRepo->sanitizeAndValidateSvg($rawSvg);
            if ($svgBody === null) {
                wp_die('Visual resource failed safety validation.', 'Unprocessable Entity', ['response' => 422]);
            }
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: ' . $mime);
        header('Cache-Control: private, no-store, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; sandbox;");

        if ($svgBody !== null) {
            header('Content-Length: ' . (string) strlen($svgBody));
            echo $svgBody;
        } else {
            header('Content-Length: ' . (string) filesize($filePath));
            readfile($filePath);
        }
        exit;
    }

    /**
     * Get lesson exploration spec and student state.
     */
    public function getLessonExploration(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized for target student.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview) {
            if ($lesson->status !== 'published' || $course->status !== 'published') {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            if (!$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
                return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
            }
        }

        $reconcileActionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;

        try {
            $payload = $this->getExplorationRepo()->getClientSafeExplorationPayload(
                $targetStudentId,
                $lessonId,
                $this->isParentCaller($userId, $targetStudentId),
                $allowPreview,
                $reconcileActionId
            );
            if (!$payload) {
                return new WP_REST_Response([
                    'error'   => 'not_found',
                    'message' => 'No published exploration is configured for this lesson.',
                ], 404);
            }

            return new WP_REST_Response([
                'success'           => true,
                'lesson_id'         => $lessonId,
                'student_id'        => $targetStudentId,
                'spec'              => $payload['spec'],
                'state'             => $payload['state'],
                'reconciled_action' => $payload['reconciled_action'],
                'reconciled'        => $payload['reconciled_action'],
            ], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Save student prediction choice for an exploration.
     */
    public function saveExplorationPrediction(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to write for target student.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        if (!$this->getExplorationRepo()->getExplorationSpecForLesson($lessonId, false)) {
            return new WP_REST_Response(['error' => 'not_found', 'message' => 'No published exploration is configured for this lesson.'], 404);
        }

        if (!empty($params['test_force_failure'])) {
            return new WP_REST_Response(['error' => 'server_error', 'message' => 'Simulated server error before persistence.'], 500);
        }

        $predictionChoice = trim((string) ($params['prediction_choice'] ?? ''));
        if ($predictionChoice === '') {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Prediction choice is required.'], 400);
        }
        $reasoning = isset($params['reasoning']) ? (string) $params['reasoning'] : null;
        $actionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;

        try {
            $state = $this->getExplorationRepo()->recordPrediction($targetStudentId, $lessonId, $predictionChoice, $reasoning, $actionId);
            $safePayload = $this->getExplorationRepo()->getClientSafeExplorationPayload($targetStudentId, $lessonId, false, $allowPreview);
            $isReplayed = !empty($state['idempotent_replay']);
            return new WP_REST_Response([
                'success'           => true,
                'idempotent_replay' => $isReplayed,
                'replayed'          => $isReplayed,
                'action_id'         => $state['action_id'] ?? $actionId,
                'lesson_id'         => $lessonId,
                'student_id'        => $targetStudentId,
                'spec'              => $safePayload['spec'] ?? null,
                'state'             => $state,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = ($code === 409 || strpos(strtolower($e->getMessage()), 'conflict') !== false || strpos(strtolower($e->getMessage()), 'violation') !== false || strpos(strtolower($e->getMessage()), 'locked') !== false)
                ? 409
                : ($code === 404 ? 404 : 400);
            return new WP_REST_Response(['error' => $status === 409 ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Update interactive model parameter (distance r) or confirm reset and record state.
     */
    public function saveExplorationModel(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to write for target student.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        if (!$this->getExplorationRepo()->getExplorationSpecForLesson($lessonId, false)) {
            return new WP_REST_Response(['error' => 'not_found', 'message' => 'No published exploration is configured for this lesson.'], 404);
        }

        if (!empty($params['test_force_failure'])) {
            return new WP_REST_Response(['error' => 'server_error', 'message' => 'Simulated server error before persistence.'], 500);
        }

        $hasDistanceParam = array_key_exists('distance_r', $params) && $params['distance_r'] !== null && $params['distance_r'] !== '';
        $isReset = !empty($params['reset']) || !empty($params['is_reset']);
        $continueToExplain = !empty($params['continue_to_explain']) || !empty($params['advance_to_explain']);
        $distanceR = $hasDistanceParam ? (float) $params['distance_r'] : ($continueToExplain ? null : 0.50);
        $actionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;
        $clientSeq = isset($params['client_seq']) && is_numeric($params['client_seq']) ? (int) $params['client_seq'] : null;

        try {
            $state = $this->getExplorationRepo()->updateExplorationModel(
                $targetStudentId,
                $lessonId,
                $distanceR,
                1.00,
                $isReset,
                $actionId,
                $clientSeq,
                $continueToExplain
            );
            $safePayload = $this->getExplorationRepo()->getClientSafeExplorationPayload($targetStudentId, $lessonId, false, $allowPreview);
            $isReplayed = !empty($state['idempotent_replay']);
            $isStale = !empty($state['stale_ignored']) || !empty($state['ignored_stale']);
            $staleAdjustmentIgnored = !empty($state['stale_adjustment_ignored']);
            return new WP_REST_Response([
                'success'                  => true,
                'applied'                  => !$isStale,
                'idempotent_replay'        => $isReplayed,
                'replayed'                 => $isReplayed,
                'stale_ignored'            => $isStale,
                'ignored_stale'            => $isStale,
                'stale_adjustment_ignored' => $staleAdjustmentIgnored,
                'action_id'                => $state['action_id'] ?? $actionId,
                'ignored_action_id'        => $state['ignored_action_id'] ?? null,
                'lesson_id'                => $lessonId,
                'student_id'               => $targetStudentId,
                'spec'                     => $safePayload['spec'] ?? null,
                'state'                    => $state,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = ($code === 409 || strpos(strtolower($e->getMessage()), 'conflict') !== false || strpos(strtolower($e->getMessage()), 'violation') !== false)
                ? 409
                : ($code === 404 ? 404 : 400);
            return new WP_REST_Response(['error' => $status === 409 ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Save student explanation and reveal authored key points.
     */
    public function saveExplorationExplanation(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to write for target student.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        if (!$this->getExplorationRepo()->getExplorationSpecForLesson($lessonId, false)) {
            return new WP_REST_Response(['error' => 'not_found', 'message' => 'No published exploration is configured for this lesson.'], 404);
        }

        if (!empty($params['test_force_failure'])) {
            return new WP_REST_Response(['error' => 'server_error', 'message' => 'Simulated server error before persistence.'], 500);
        }

        $text = trim((string) ($params['explanation_text'] ?? ''));
        $actionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;

        try {
            $state = $this->getExplorationRepo()->recordExplanation($targetStudentId, $lessonId, $text, $actionId);
            $safePayload = $this->getExplorationRepo()->getClientSafeExplorationPayload($targetStudentId, $lessonId, false, $allowPreview);
            $isReplayed = !empty($state['idempotent_replay']);
            return new WP_REST_Response([
                'success'             => true,
                'idempotent_replay'   => $isReplayed,
                'replayed'            => $isReplayed,
                'action_id'           => $state['action_id'] ?? $actionId,
                'lesson_id'           => $lessonId,
                'student_id'          => $targetStudentId,
                'authored_key_points' => $state['authored_key_points'] ?? [],
                'comparison_choices'  => $state['comparison_choices'] ?? [],
                'spec'                => $safePayload['spec'] ?? null,
                'state'               => $state,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = ($code === 409 || strpos(strtolower($e->getMessage()), 'conflict') !== false || strpos(strtolower($e->getMessage()), 'violation') !== false)
                ? 409
                : ($code === 404 ? 404 : 400);
            return new WP_REST_Response(['error' => $status === 409 ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Save self-reflection comparison choice or record skip.
     */
    public function saveExplorationReflection(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'session_expired', 'message' => 'Unauthorized: Login required.'], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to write for target student.'], 403);
        }

        if ($lesson->status !== 'published' || $course->status !== 'published') {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        if (!$allowPreview && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        if (!$this->getExplorationRepo()->getExplorationSpecForLesson($lessonId, false)) {
            return new WP_REST_Response(['error' => 'not_found', 'message' => 'No published exploration is configured for this lesson.'], 404);
        }

        if (!empty($params['test_force_failure'])) {
            return new WP_REST_Response(['error' => 'server_error', 'message' => 'Simulated server error before persistence.'], 500);
        }

        $choice = isset($params['comparison_choice']) ? (string) $params['comparison_choice'] : null;
        $skipped = !empty($params['skipped']);
        $note = isset($params['note']) ? (string) $params['note'] : null;
        $actionId = isset($params['action_id']) ? trim((string) $params['action_id']) : null;

        try {
            $state = $this->getExplorationRepo()->recordReflection($targetStudentId, $lessonId, $choice, $skipped, $note, $actionId);
            $safePayload = $this->getExplorationRepo()->getClientSafeExplorationPayload($targetStudentId, $lessonId, false, $allowPreview);
            $isReplayed = !empty($state['idempotent_replay']);
            return new WP_REST_Response([
                'success'           => true,
                'idempotent_replay' => $isReplayed,
                'replayed'          => $isReplayed,
                'action_id'         => $state['action_id'] ?? $actionId,
                'lesson_id'         => $lessonId,
                'student_id'        => $targetStudentId,
                'spec'              => $safePayload['spec'] ?? null,
                'state'             => $state,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = ($code === 409 || strpos(strtolower($e->getMessage()), 'conflict') !== false || strpos(strtolower($e->getMessage()), 'violation') !== false)
                ? 409
                : ($code === 404 ? 404 : 400);
            return new WP_REST_Response(['error' => $status === 409 ? 'conflict' : 'bad_request', 'message' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'server_error', 'message' => 'An unexpected server error occurred. Please try again.']);
        }
    }

    /**
     * Enrich Concept Library payload with student bookmarks and validated lesson player deep-link URLs.
     */
    protected function buildStudentConceptLibraryPayload(int $studentId, array $queryParams = [], bool $allowPreview = false): array {
        $filters = [
            'subject' => isset($queryParams['subject']) ? (string) $queryParams['subject'] : (isset($queryParams['lib_subject']) ? (string) $queryParams['lib_subject'] : 'all'),
            'chapter' => isset($queryParams['chapter']) ? (string) $queryParams['chapter'] : (isset($queryParams['lib_chapter']) ? (string) $queryParams['lib_chapter'] : 'all'),
            'type'    => isset($queryParams['type']) ? (string) $queryParams['type'] : (isset($queryParams['lib_type']) ? (string) $queryParams['lib_type'] : 'all'),
            'q'       => isset($queryParams['q']) ? (string) $queryParams['q'] : (isset($queryParams['lib_q']) ? (string) $queryParams['lib_q'] : ''),
        ];

        $library = $this->courseRepo->getConceptLibraryForStudent($studentId, $filters, $allowPreview, false);

        // Look up canonical bookmarks specifically for the displayed resources (no student-wide row cap).
        // Treat lookup failure honestly as 'unknown' rather than 'unsaved'.
        $bookmarksByLookup = [];
        $bookmarksLookupStatus = 'ok';
        $displayedResources = array_merge($library['resources'] ?? [], $library['all_resources'] ?? []);
        try {
            $bookmarksByLookup = $this->getBookmarkRepo()->getBookmarksForResources($studentId, $displayedResources);
        } catch (\Throwable $e) {
            $bookmarksLookupStatus = 'unknown';
            $bookmarksByLookup = [];
        }
        $library['bookmarks_status'] = $bookmarksLookupStatus;

        $activeFilters = $library['active_filters'] ?? [
            'subject' => 'all',
            'chapter' => 'all',
            'type'    => 'all',
            'q'       => '',
        ];

        $enrichResource = function (array $item) use ($bookmarksByLookup, $bookmarksLookupStatus, $activeFilters, $allowPreview): array {
            $lessonId = (int) ($item['lesson_id'] ?? 0);
            $resKey = strtolower(trim((string) ($item['resource_key'] ?? '')));
            $lookup = strtolower(trim((string) ($item['bookmark_lookup'] ?? ($lessonId . ':' . $resKey))));
            $matchedBm = ($bookmarksLookupStatus === 'ok') ? ($bookmarksByLookup[$lookup] ?? null) : null;

            if ($bookmarksLookupStatus === 'unknown') {
                $item['bookmark_status'] = 'unknown';
                $item['is_saved'] = null;
                $item['bookmark_id'] = null;
                $item['bookmark_title'] = null;
            } else {
                $item['bookmark_status'] = $matchedBm !== null ? 'saved' : 'unsaved';
                $item['is_saved'] = $matchedBm !== null;
                $item['bookmark_id'] = $matchedBm ? (int) ($matchedBm['id'] ?? 0) : null;
                $item['bookmark_title'] = $matchedBm ? (string) ($matchedBm['title'] ?? '') : null;
            }

            // Build canonical lesson player URL with exact tab/item deep-link and return_to=library context
            $lessonUrlArgs = [
                'tab'       => (string) ($item['open_tab'] ?? 'visuals'),
                'return_to' => 'library',
            ];
            $paramKey = (string) ($item['open_param_key'] ?? '');
            $paramVal = (string) ($item['open_param_val'] ?? '');
            if ($paramKey !== '' && $paramVal !== '') {
                $lessonUrlArgs[$paramKey] = $paramVal;
            }
            if (($activeFilters['q'] ?? '') !== '') {
                $lessonUrlArgs['lib_q'] = rawurlencode((string) $activeFilters['q']);
            }
            if (($activeFilters['subject'] ?? 'all') !== 'all') {
                $lessonUrlArgs['lib_subject'] = rawurlencode((string) $activeFilters['subject']);
            }
            if (($activeFilters['chapter'] ?? 'all') !== 'all') {
                $lessonUrlArgs['lib_chapter'] = rawurlencode((string) $activeFilters['chapter']);
            }
            if (($activeFilters['type'] ?? 'all') !== 'all') {
                $lessonUrlArgs['lib_type'] = rawurlencode((string) $activeFilters['type']);
            }
            if (!empty($item['item_key'])) {
                $lessonUrlArgs['lib_item'] = rawurlencode((string) $item['item_key']);
            }
            if ($allowPreview) {
                $lessonUrlArgs['preview'] = '1';
            }

            $baseLessonUrl = site_url('/dashboard/courses/lesson/' . $lessonId);
            $item['open_url'] = add_query_arg($lessonUrlArgs, $baseLessonUrl);
            return $item;
        };

        $library['resources'] = array_map($enrichResource, $library['resources'] ?? []);
        $library['all_resources'] = array_map($enrichResource, $library['all_resources'] ?? []);

        return $library;
    }

    /**
     * REST GET /courses/library
     * Returns published, entitled RECONNECT Concept Library resources filtered by subject, chapter, type, and search query.
     */
    public function getConceptLibrary(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Forbidden: Unauthorized student access.',
            ], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
            ? cnm_evaluate_subtool_access($targetStudentId, 'reconnect', 'reconnect_library_preview', false)
            : ['allowed' => false];
        $hasReconnectEntitlement = $allowPreview
            || $this->entitlementRepo->hasAccess($targetStudentId, 'reconnect')
            || !empty($subtoolAccess['allowed']);

        if (!$hasReconnectEntitlement) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Forbidden: Active RECONNECT product entitlement required.',
            ], 403);
        }

        $params = $this->extractLibraryQueryParams($request);

        try {
            $libraryPayload = $this->buildStudentConceptLibraryPayload($targetStudentId, $params, $allowPreview);
            return new WP_REST_Response([
                'success'    => true,
                'student_id' => $targetStudentId,
                'library'    => $libraryPayload,
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'error'   => 'query_failure',
                'state'   => 'query_failure',
                'message' => 'Concept Library resources could not be loaded right now. Please retry.',
            ], 500);
        }
    }

    /**
     * Web GET /dashboard/courses/library (and /dashboard/courses?view=library)
     * Renders the RECONNECT v1 Slice 5A Concept Library page within the RECONNECT shell.
     */
    public function showConceptLibraryWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }

        $studentId = $this->resolveWebTargetStudentId($currentUserId);
        if (!$this->authorizeCaller($currentUserId, $studentId, 'read')) {
            wp_die('Forbidden: Unauthorized student workspace access.', 'Access Denied', ['response' => 403]);
        }

        $allowPreview = $this->isAdminPreviewRequested();
        $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
            ? cnm_evaluate_subtool_access($studentId, 'reconnect', 'reconnect_library_preview', false)
            : ['allowed' => false];
        $hasReconnectEntitlement = $allowPreview
            || $this->entitlementRepo->hasAccess($studentId, 'reconnect')
            || !empty($subtoolAccess['allowed']);

        if (!$hasReconnectEntitlement) {
            wp_die('You do not have an active RECONNECT entitlement to access the Concept Library.', 'Access Denied', ['response' => 403]);
        }

        $courses = [];
        try {
            $courses = $this->courseRepo->getAccessibleCourses($studentId);
        } catch (\Throwable $e) {
            $courses = [];
        }

        $queryParams = $_GET;
        $libraryStatus = 'ok';
        $libraryPayload = [
            'resources'             => [],
            'all_resources'         => [],
            'unavailable_resources' => [],
            'subjects'              => [],
            'chapters'              => [],
            'type_counts'           => ['all' => 0, 'visual' => 0, 'formula_chart' => 0, 'handbook' => 0],
            'total_published'       => 0,
            'filtered_count'        => 0,
            'unavailable_count'     => 0,
            'bookmarks_status'      => 'ok',
            'active_filters'        => [
                'subject' => isset($queryParams['subject']) ? strtolower(trim(sanitize_text_field((string) $queryParams['subject']))) : (isset($queryParams['lib_subject']) ? strtolower(trim(sanitize_text_field((string) $queryParams['lib_subject']))) : 'all'),
                'chapter' => isset($queryParams['chapter']) ? strtolower(trim(sanitize_text_field((string) $queryParams['chapter']))) : (isset($queryParams['lib_chapter']) ? strtolower(trim(sanitize_text_field((string) $queryParams['lib_chapter']))) : 'all'),
                'type'    => isset($queryParams['type']) && in_array(strtolower(trim((string) $queryParams['type'])), ['visual', 'formula_chart', 'handbook'], true) ? strtolower(trim((string) $queryParams['type'])) : (isset($queryParams['lib_type']) && in_array(strtolower(trim((string) $queryParams['lib_type'])), ['visual', 'formula_chart', 'handbook'], true) ? strtolower(trim((string) $queryParams['lib_type'])) : 'all'),
                'q'       => isset($queryParams['q']) ? substr(trim(sanitize_text_field((string) $queryParams['q'])), 0, 100) : (isset($queryParams['lib_q']) ? substr(trim(sanitize_text_field((string) $queryParams['lib_q'])), 0, 100) : ''),
            ],
            'has_active_filters'    => false,
            'has_search_query'      => false,
        ];

        try {
            $libraryPayload = $this->buildStudentConceptLibraryPayload($studentId, $queryParams, $allowPreview);
        } catch (\Throwable $e) {
            $libraryStatus = 'query_failure';
        }

        $restoredItemKey = '';
        if (!empty($queryParams['item']) && is_string($queryParams['item'])) {
            $cand = trim(sanitize_text_field($queryParams['item']));
            if (preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cand)) {
                $restoredItemKey = $cand;
            }
        } elseif (!empty($queryParams['lib_item']) && is_string($queryParams['lib_item'])) {
            $cand = trim(sanitize_text_field($queryParams['lib_item']));
            if (preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cand)) {
                $restoredItemKey = $cand;
            }
        }

        $firstCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
        $chapterMapUrl = $firstCourseId > 0
            ? site_url('/dashboard/courses/' . $firstCourseId)
            : site_url('/dashboard/courses');

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        echo $this->view->render('courses/library', [
            'title'                     => 'Concept Library · CNM RECONNECT',
            'breadcrumb'                => 'Workspace / RECONNECT / Concept Library',
            'context'                   => 'reconnect',
            'active_target'             => 'library',
            'chapter_map_url'           => $chapterMapUrl,
            'courses'                   => $courses,
            'library'                   => $libraryPayload,
            'library_status'            => $libraryStatus,
            'restored_item_key'         => $restoredItemKey,
            'has_reconnect_entitlement' => $hasReconnectEntitlement,
            'isAdminPreview'            => $allowPreview,
            'studentId'                 => $studentId,
            'app_css_url'               => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'                => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    /* -------------------------------------------------------------------------
     * RECONNECT v1 Slice 5B — My Revisit List & Personal Understanding Self-Report
     * ---------------------------------------------------------------------- */

    /**
     * Extract My Revisit List query parameters strictly from URL and query parameters.
     */
    protected function extractRevisitQueryParams(WP_REST_Request $request): array {
        return array_merge($request->get_url_params(), $request->get_query_params());
    }

    /**
     * Resolve subject, chapter, and subtopic taxonomy metadata for a RECONNECT course/lesson.
     */
    protected function resolveRevisitTaxonomyContext(
        int $courseId,
        ?object $courseObj,
        int $lessonId,
        string $fallbackLessonTitle = '',
        int $sectionId = 0,
        string $fallbackSectionTitle = '',
        array $preloadedMeta = []
    ): array {
        $courseMeta = $courseId > 0
            ? ($preloadedMeta['course'][$courseId] ?? $this->courseRepo->getCourseMeta($courseId))
            : [];
        $lessonMeta = $lessonId > 0
            ? ($preloadedMeta['lesson'][$lessonId] ?? $this->courseRepo->getLessonMeta($lessonId))
            : [];
        $secMeta    = $sectionId > 0
            ? ($preloadedMeta['section'][$sectionId] ?? $this->courseRepo->getSectionMeta($sectionId))
            : [];

        $effSubTopicId = !empty($lessonMeta['sub_topic_id'])
            ? (int) $lessonMeta['sub_topic_id']
            : (!empty($secMeta['sub_topic_id']) ? (int) $secMeta['sub_topic_id'] : null);
        $effTopicId = !empty($lessonMeta['topic_id'])
            ? (int) $lessonMeta['topic_id']
            : (!empty($secMeta['topic_id']) ? (int) $secMeta['topic_id'] : null);
        $effSubjectId = !empty($lessonMeta['subject_id'])
            ? (int) $lessonMeta['subject_id']
            : (!empty($secMeta['subject_id'])
                ? (int) $secMeta['subject_id']
                : (!empty($courseMeta['subject_id']) ? (int) $courseMeta['subject_id'] : null));

        $tax = $this->courseRepo->resolveAcademicTaxonomy($effSubTopicId, $effTopicId, $effSubjectId);

        $subjectName = trim((string) (
            $tax['subject_name']
            ?? ($lessonMeta['subject_name'] ?? null)
            ?? ($secMeta['subject_name'] ?? null)
            ?? ($courseMeta['subject_name'] ?? '')
        ));
        if ($subjectName === '' && $effSubjectId !== null) {
            $subjectIdMap = [
                1 => 'Mathematics',
                2 => 'Physics',
                3 => 'Chemistry',
                4 => 'Biology',
            ];
            if (isset($subjectIdMap[$effSubjectId])) {
                $subjectName = $subjectIdMap[$effSubjectId];
            }
        }
        if (strcasecmp($subjectName, 'Math') === 0) {
            $subjectName = 'Mathematics';
        }
        if ($subjectName === '') {
            $courseTitle = $courseObj ? (string) ($courseObj->title ?? '') : '';
            if (stripos($courseTitle, 'Physics') !== false) {
                $subjectName = 'Physics';
            } elseif (stripos($courseTitle, 'Chemistry') !== false) {
                $subjectName = 'Chemistry';
            } elseif (stripos($courseTitle, 'Mathematics') !== false || stripos($courseTitle, 'Maths') !== false) {
                $subjectName = 'Mathematics';
            } elseif (stripos($courseTitle, 'Biology') !== false) {
                $subjectName = 'Biology';
            } else {
                $subjectName = 'General';
            }
        }
        $subjectKey = strtolower(sanitize_title($subjectName));

        $chapterTitle = trim($fallbackSectionTitle);
        if ($chapterTitle === '' && !empty($tax['topic_name'])) {
            $chapterTitle = trim((string) $tax['topic_name']);
        }
        if ($chapterTitle === '' && $courseObj) {
            $chapterTitle = trim((string) ($courseObj->title ?? 'Chapter'));
        }
        if ($chapterTitle === '') {
            $chapterTitle = 'Chapter';
        }

        $subTopicName = !empty($tax['sub_topic_name']) ? trim((string) $tax['sub_topic_name']) : null;

        return [
            'subject_name'         => $subjectName,
            'subject_key'          => $subjectKey,
            'chapter_title'        => $chapterTitle,
            'sub_topic_id'         => $effSubTopicId,
            'sub_topic_name'       => ($subTopicName !== '') ? $subTopicName : null,
            'has_subtopic_mapping' => ($subTopicName !== null && $subTopicName !== ''),
            'lesson_meta'          => $lessonMeta,
        ];
    }

    /**
     * REST GET /courses/lessons/{id}/understanding
     * Returns the student's explicit understanding self-report for a RECONNECT lesson.
     */
    public function getLessonUnderstanding(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'message' => 'Unauthorized: Login required.',
            ], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Invalid lesson ID.'], 400);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'read')) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Caller not authorized for target student.'], 403);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $reconcileActionId = isset($params['reconcile_action_id']) ? sanitize_text_field((string) $params['reconcile_action_id']) : null;
        $isParent = $this->isParentCaller($userId, $targetStudentId);

        try {
            $understanding = $this->getExplorationRepo()->getLessonUnderstandingState(
                $targetStudentId,
                $lessonId,
                $isParent,
                $reconcileActionId
            );
            $isPublished = ((string) ($lesson->status ?? '') === 'published' && (string) ($course->status ?? '') === 'published');
            if (!$isAdmin && !$isPublished && empty($understanding['has_report'])) {
                return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
            }
            $understanding['source_status'] = $isPublished ? 'available' : 'unavailable';
            return new WP_REST_Response([
                'success'       => true,
                'lesson_id'     => $lessonId,
                'student_id'    => $targetStudentId,
                'understanding' => $understanding,
            ], 200);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('und_get_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Lesson Understanding Fetch Error: " . $e->getMessage());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while checking understanding status. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * REST POST /courses/lessons/{id}/understanding
     * Updates the student's personal understanding self-report ('still_unclear' | 'clear_to_me').
     * Strictly personal self-report: never modifies checkpoint results, test scores, topic ratings, XP, or planner state.
     */
    public function saveLessonUnderstanding(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'message' => 'Unauthorized: Login required.',
            ], 401);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Invalid lesson ID.'], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $userId);
        if (!$this->authorizeCaller($userId, $targetStudentId, 'write')) {
            return new WP_REST_Response(['error' => 'Forbidden: Caller not authorized to update personal understanding.'], 403);
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        $course = $lesson ? $this->courseRepo->getCourseById((int) $lesson->course_id) : null;
        if (!$lesson || !$course) {
            return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Associated course/lesson not found.'], 404);
        }

        if (strtolower((string) ($course->product_code ?? '')) !== 'reconnect') {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => 'Personal understanding self-reports apply only to RECONNECT lessons.'], 400);
        }

        $isAdmin = user_can($userId, 'manage_options') || current_user_can('manage_options');
        if (!$isAdmin && !$this->entitlementRepo->hasAccess($targetStudentId, (string) $course->product_code)) {
            return new WP_REST_Response(['error' => 'access_removed', 'message' => 'Forbidden: Active course entitlement required.'], 403);
        }

        $rawState = isset($params['state']) ? trim((string) $params['state']) : '';
        $note = array_key_exists('note', $params) && $params['note'] !== null ? sanitize_textarea_field((string) $params['note']) : null;
        $actionId = isset($params['action_id']) ? sanitize_text_field(trim((string) $params['action_id'])) : null;

        try {
            $isPublished = ((string) ($lesson->status ?? '') === 'published' && (string) ($course->status ?? '') === 'published');
            if (!$isAdmin && !$isPublished) {
                $existingReport = $this->getExplorationRepo()->getLessonUnderstandingState($targetStudentId, $lessonId, false);
                if (empty($existingReport['has_report'])) {
                    return new WP_REST_Response(['error' => 'unpublished', 'message' => 'Forbidden: Lesson or course is not published.'], 403);
                }
            }

            $updated = $this->getExplorationRepo()->recordLessonUnderstanding(
                $targetStudentId,
                $lessonId,
                $rawState,
                $note,
                $actionId
            );
            $updated['source_status'] = $isPublished ? 'available' : 'unavailable';
            $isReplayed = !empty($updated['idempotent_replay']);

            return new WP_REST_Response([
                'success'            => true,
                'idempotent_replay'  => $isReplayed,
                'replayed'           => $isReplayed,
                'superseded'         => !empty($updated['superseded']),
                'action_id'          => $updated['action_id'] ?? $actionId,
                'replayed_action_id' => $updated['replayed_action_id'] ?? ($isReplayed ? $actionId : null),
                'lesson_id'          => $lessonId,
                'student_id'         => $targetStudentId,
                'understanding'      => $updated,
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => 'validation_error', 'message' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            if ($code === 409 || strpos(strtolower($e->getMessage()), 'conflict') !== false) {
                return new WP_REST_Response(['error' => 'action_conflict', 'message' => $e->getMessage()], 409);
            }
            $correlationId = 'err_' . substr(md5(uniqid('und_save_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Lesson Understanding Runtime Error: " . $e->getMessage());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while updating understanding status. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('und_save_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Lesson Understanding Save Error: " . $e->getMessage());
            return new WP_REST_Response([
                'error'          => 'server_error',
                'message'        => 'An internal error occurred while updating understanding status. Please try again.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Build the authoritative RECONNECT v1 Slice 5B My Revisit List payload for a student.
     *
     * Strictly read-only (zero DB mutations). Combines:
     * 1. Saved references (`wp_cnm_lesson_bookmarks`: video_moment, concept_visual, formula_resource, handbook_section)
     * 2. Still unclear concepts (`wp_cnm_universal_tool_states` explicit student self-reports only)
     * 3. Checks to revisit (`wp_cnm_checkpoint_attempts` completed RECONNECT attempts + `wp_cnm_review_items` scheduling)
     *
     * Never exposes private doubt drafts (`reconnect_doubt_drafts`), never infers weakness from bookmarks,
     * never infers `Still unclear` from scores, and keeps first-attempt check results separate from practice retries.
     */
    protected function buildStudentRevisitListPayload(
        int $studentId,
        array $queryParams = [],
        bool $allowPreview = false,
        bool $isParentCaller = false
    ): array {
        global $wpdb;

        $rawCat = isset($queryParams['category']) && is_string($queryParams['category'])
            ? $queryParams['category']
            : (isset($queryParams['rev_category']) && is_string($queryParams['rev_category']) ? $queryParams['rev_category'] : 'all');
        $activeCategory = strtolower(trim(sanitize_key($rawCat)));
        if (!in_array($activeCategory, ['all', 'saved', 'unclear', 'checks'], true)) {
            $activeCategory = 'all';
        }

        $rawSubj = isset($queryParams['subject']) && is_string($queryParams['subject'])
            ? $queryParams['subject']
            : (isset($queryParams['rev_subject']) && is_string($queryParams['rev_subject']) ? $queryParams['rev_subject'] : 'all');
        $activeSubject = strtolower(trim(sanitize_text_field($rawSubj)));
        if ($activeSubject === '' || !preg_match('/^[a-z0-9_\-]+$/', $activeSubject)) {
            $activeSubject = 'all';
        }

        // Load RECONNECT courses (excluding legacy test fixtures) and verify DB query health
        $coursesTable = $wpdb->prefix . 'cnm_courses';
        $wpdb->last_error = '';
        $courseRows = $wpdb->get_results(
            "SELECT * FROM {$coursesTable} WHERE product_code = 'reconnect'" . \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter() . " ORDER BY sort_order ASC, id ASC"
        );
        if ($courseRows === null || !empty($wpdb->last_error)) {
            throw new \RuntimeException('Database error loading RECONNECT courses for revisit list: ' . ($wpdb->last_error ?: 'Query failed'));
        }

        $entitledCoursesById = [];
        $subjectsFacetMap = [];
        $revisitCourseMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
            'course',
            array_map(static fn($cObj): int => (int) ($cObj->id ?? 0), $courseRows)
        );
        $revisitPreloadedMeta = ['course' => $revisitCourseMetaMap, 'section' => [], 'lesson' => []];

        foreach ($courseRows as $cObj) {
            $cid = (int) ($cObj->id ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $prod = strtolower(trim((string) ($cObj->product_code ?? 'reconnect')));
            if ($prod !== 'reconnect') {
                continue;
            }
            $isEntitled = $allowPreview || $this->entitlementRepo->hasAccess($studentId, (string) $cObj->product_code);
            if (!$isEntitled) {
                continue;
            }
            $entitledCoursesById[$cid] = $cObj;

            if ((string) ($cObj->status ?? '') === 'published' || $allowPreview) {
                $cTax = $this->resolveRevisitTaxonomyContext($cid, $cObj, 0, '', 0, '', $revisitPreloadedMeta);
                $sKey = $cTax['subject_key'];
                if (!isset($subjectsFacetMap[$sKey])) {
                    $subjectsFacetMap[$sKey] = [
                        'key'   => $sKey,
                        'name'  => $cTax['subject_name'],
                        'count' => 0,
                    ];
                }
            }
        }

        $buildReturnParams = function (string $itemKey) use ($activeCategory, $activeSubject, $allowPreview): array {
            $args = ['return_to' => 'revisit'];
            if ($activeCategory !== 'all') {
                $args['rev_category'] = $activeCategory;
            }
            if ($activeSubject !== 'all') {
                $args['rev_subject'] = $activeSubject;
            }
            if ($itemKey !== '') {
                $args['rev_item'] = $itemKey;
            }
            if ($allowPreview) {
                $args['preview'] = '1';
            }
            return $args;
        };

        $allItems = [];
        $unmappedSubtopicCount = 0;

        // ---------------------------------------------------------------------
        // 1. SAVED REFERENCES (`wp_cnm_lesson_bookmarks`)
        // ---------------------------------------------------------------------
        $rawBookmarks = $this->getBookmarkRepo()->getAllBookmarksForRevisitList($studentId);
        $bookmarksByLesson = [];
        foreach ($rawBookmarks as $bm) {
            $lid = (int) ($bm['lesson_id'] ?? 0);
            $cid = (int) ($bm['joined_course_id'] ?? ($bm['lesson_course_id'] ?? ($bm['course_id'] ?? 0)));
            if ($cid <= 0 || !isset($entitledCoursesById[$cid])) {
                continue;
            }
            if (!isset($bookmarksByLesson[$lid])) {
                $bookmarksByLesson[$lid] = [];
            }
            $bookmarksByLesson[$lid][] = $bm;
        }

        $bmLessonIds = [];
        $bmSectionIds = [];
        foreach ($bookmarksByLesson as $bLid => $bList) {
            if ($bLid > 0) {
                $bmLessonIds[] = (int) $bLid;
            }
            foreach ($bList as $bRow) {
                if (!empty($bRow['lesson_section_id'])) {
                    $bmSectionIds[] = (int) $bRow['lesson_section_id'];
                }
            }
        }
        if (!empty($bmLessonIds)) {
            $revisitPreloadedMeta['lesson'] += \CNM\Dashboard\Database\EntityMetaRepository::getMany('lesson', $bmLessonIds);
        }
        if (!empty($bmSectionIds)) {
            $revisitPreloadedMeta['section'] += \CNM\Dashboard\Database\EntityMetaRepository::getMany('section', $bmSectionIds);
        }

        foreach ($bookmarksByLesson as $lid => $lessonBookmarks) {
            $enrichedList = $lid > 0
                ? $this->enrichBookmarksWithSourceStatus($lessonBookmarks, $lid, null, $allowPreview)
                : $lessonBookmarks;

            foreach ($enrichedList as $bm) {
                $bmId = (int) ($bm['id'] ?? 0);
                $cid = (int) ($bm['joined_course_id'] ?? ($bm['lesson_course_id'] ?? ($bm['course_id'] ?? 0)));
                if ($bmId <= 0 || !isset($entitledCoursesById[$cid])) {
                    continue;
                }
                $courseObj = $entitledCoursesById[$cid];
                $secId = (int) ($bm['lesson_section_id'] ?? 0);
                $secTitle = (string) ($bm['section_title'] ?? '');
                $lessonTitle = trim((string) ($bm['lesson_title'] ?? ''));
                if ($lessonTitle === '') {
                    $lessonTitle = 'Lesson #' . $lid;
                }

                $taxCtx = $this->resolveRevisitTaxonomyContext($cid, $courseObj, $lid, $lessonTitle, $secId, $secTitle, $revisitPreloadedMeta);
                $subjKey = $taxCtx['subject_key'];
                $subjName = $taxCtx['subject_name'];
                if (!isset($subjectsFacetMap[$subjKey])) {
                    $subjectsFacetMap[$subjKey] = ['key' => $subjKey, 'name' => $subjName, 'count' => 0];
                }

                $refType = \CNM\Dashboard\Database\LessonBookmarkRepository::normalizeReferenceType((string) ($bm['reference_type'] ?? 'video_moment'));
                $ts = max(0, (int) ($bm['timestamp_seconds'] ?? 0));
                $tsLabel = gmdate('i:s', $ts);
                $sourceId = trim((string) ($bm['source_id'] ?? ''));
                $resourceKey = trim((string) ($bm['resource_key'] ?? ''));
                if ($resourceKey === '') {
                    $resourceKey = \CNM\Dashboard\Database\LessonBookmarkRepository::buildCanonicalResourceKey($refType, $sourceId, $ts);
                }

                $personalLabel = trim((string) ($bm['title'] ?? ''));
                $sourceTitle = trim((string) ($bm['current_source_title'] ?? ($bm['source_title'] ?? '')));
                if ($sourceTitle === '') {
                    $sourceTitle = $refType === 'video_moment' ? ($lessonTitle . ' @ ' . $tsLabel) : $lessonTitle;
                }
                $displayTitle = $personalLabel !== '' ? $personalLabel : $sourceTitle;

                $noteVal = isset($bm['note']) && is_string($bm['note']) && trim($bm['note']) !== ''
                    ? ($isParentCaller ? '[Private to student]' : trim($bm['note']))
                    : null;

                $lessonPub = ($lid > 0 && ((string) ($bm['lesson_status'] ?? '') === 'published' || $allowPreview));
                $coursePub = (((string) ($courseObj->status ?? '') === 'published') || $allowPreview);
                $sourceStatus = (string) ($bm['source_status'] ?? (($lessonPub && $coursePub) ? 'available' : 'unavailable'));
                $sourceMessage = (string) ($bm['source_status_message'] ?? '');
                if ((!$lessonPub || !$coursePub) && $sourceStatus === 'available') {
                    $sourceStatus = 'unavailable';
                    $sourceMessage = 'This lesson is currently unavailable. Your saved reference is preserved.';
                }

                $isSourceUnavailable = in_array($sourceStatus, ['unavailable', 'removed'], true) || !$lessonPub || !$coursePub;
                $canOpenExact = ($lessonPub && $coursePub && !$isSourceUnavailable);
                $canOpenLessonFallback = ($lessonPub && $coursePub && $isSourceUnavailable);

                $itemKey = 'rev_saved_bm_' . $bmId;
                $retArgs = $buildReturnParams($itemKey);
                $baseLessonUrl = site_url('/dashboard/courses/lesson/' . $lid);
                $openUrl = null;
                $openLabel = 'Open saved reference →';
                $reasonBadge = 'Saved reference';
                $reasonText = 'Saved for personal reference.';

                if ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_VIDEO_MOMENT) {
                    $reasonBadge = 'Saved · Video Moment (' . $tsLabel . ')';
                    $reasonText = 'You saved this video moment at ' . $tsLabel . ' for personal reference.';
                    $openLabel = 'Open moment (' . $tsLabel . ') →';
                    if ($canOpenExact) {
                        $openUrl = add_query_arg(array_merge(['t' => (string) $ts], $retArgs), $baseLessonUrl);
                    }
                } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_CONCEPT_VISUAL) {
                    $reasonBadge = 'Saved · Concept Visual';
                    $reasonText = 'You saved this concept diagram for personal reference.';
                    $openLabel = 'Open visual →';
                    if ($canOpenExact) {
                        $openUrl = add_query_arg(array_merge(['tab' => 'visuals', 'visual_id' => $sourceId], $retArgs), $baseLessonUrl);
                    }
                } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_FORMULA_RESOURCE) {
                    $reasonBadge = 'Saved · Formula Chart';
                    $reasonText = 'You saved this formula reference for personal reference.';
                    $openLabel = 'Open formula reference →';
                    if ($canOpenExact) {
                        if ($sourceId === 'formula_chart' || $sourceId === '') {
                            $openUrl = add_query_arg(array_merge(['tab' => 'formula-chart'], $retArgs), $baseLessonUrl);
                        } else {
                            $openUrl = add_query_arg(array_merge(['tab' => 'formula-chart', 'formula_id' => $sourceId], $retArgs), $baseLessonUrl) . '#formula-card-' . rawurlencode($sourceId);
                        }
                    }
                } elseif ($refType === \CNM\Dashboard\Database\LessonBookmarkRepository::REF_HANDBOOK_SECTION) {
                    $reasonBadge = 'Saved · Handbook Section';
                    $reasonText = 'You saved this handbook section for personal reference.';
                    $openLabel = 'Open handbook section →';
                    if ($canOpenExact) {
                        $openUrl = add_query_arg(array_merge(['tab' => 'handbook', 'section_id' => $sourceId], $retArgs), $baseLessonUrl) . '#hb-section-' . rawurlencode($sourceId);
                    }
                }

                $lessonFallbackUrl = $canOpenLessonFallback
                    ? add_query_arg($retArgs, $baseLessonUrl)
                    : null;

                $allItems[] = [
                    'item_key'              => $itemKey,
                    'canonical_key'         => 'bm:' . $lid . ':' . $resourceKey,
                    'category'              => 'saved',
                    'reason_type'           => 'saved',
                    'reason_badge'          => $reasonBadge,
                    'reason_text'           => $reasonText,
                    'reference_type'        => $refType,
                    'bookmark_id'           => $bmId,
                    'source_id'             => $sourceId,
                    'resource_key'          => $resourceKey,
                    'timestamp_seconds'     => $ts,
                    'timestamp_formatted'   => $tsLabel,
                    'title'                 => $displayTitle,
                    'personal_label'        => $personalLabel,
                    'source_title'          => $sourceTitle,
                    'note'                  => $noteVal,
                    'lesson_id'             => $lid,
                    'lesson_title'          => $lessonTitle,
                    'course_id'             => $cid,
                    'course_title'          => (string) ($courseObj->title ?? ''),
                    'section_id'            => $secId,
                    'chapter_title'         => $taxCtx['chapter_title'],
                    'subject_key'           => $subjKey,
                    'subject_name'          => $subjName,
                    'sub_topic_name'        => $taxCtx['sub_topic_name'],
                    'source_status'         => $sourceStatus,
                    'source_status_message' => $sourceMessage,
                    'is_source_unavailable' => $isSourceUnavailable,
                    'can_open'              => $canOpenExact,
                    'open_url'              => $openUrl,
                    'open_label'            => $openLabel,
                    'lesson_fallback_url'   => $lessonFallbackUrl,
                    'can_edit_label'        => !$isParentCaller,
                    'can_remove'            => !$isParentCaller,
                    'updated_at'            => (string) ($bm['updated_at'] ?? ($bm['created_at'] ?? '')),
                ];
                $subjectsFacetMap[$subjKey]['count']++;
            }
        }

        // ---------------------------------------------------------------------
        // 2. STILL UNCLEAR (`wp_cnm_universal_tool_states` explicit self-reports)
        // ---------------------------------------------------------------------
        $understandingRows = $this->getExplorationRepo()->getAllUnderstandingRowsForStudent($studentId);
        foreach ($understandingRows as $uRow) {
            $tKey = (string) ($uRow['tool_key'] ?? '');
            if (!preg_match('/^lesson_(\d+)$/', $tKey, $m)) {
                continue;
            }
            $lid = (int) $m[1];
            if ($lid <= 0) {
                continue;
            }

            $uState = $this->getExplorationRepo()->getLessonUnderstandingState($studentId, $lid, $isParentCaller);
            if (($uState['state'] ?? null) !== 'still_unclear') {
                continue;
            }

            $lessonObj = $this->courseRepo->getLessonById($lid);
            if (!$lessonObj) {
                continue;
            }
            $cid = (int) ($lessonObj->course_id ?? 0);
            if ($cid <= 0 || !isset($entitledCoursesById[$cid])) {
                continue;
            }
            $courseObj = $entitledCoursesById[$cid];
            $secId = (int) ($lessonObj->section_id ?? 0);
            $secTitle = '';
            if ($secId > 0) {
                foreach ($this->courseRepo->getSectionsForCourse($cid) as $sObj) {
                    if ((int) $sObj->id === $secId) {
                        $secTitle = (string) $sObj->title;
                        break;
                    }
                }
            }

            $lessonTitle = trim((string) ($lessonObj->title ?? ('Lesson #' . $lid)));
            $taxCtx = $this->resolveRevisitTaxonomyContext($cid, $courseObj, $lid, $lessonTitle, $secId, $secTitle);
            $subjKey = $taxCtx['subject_key'];
            $subjName = $taxCtx['subject_name'];
            if (!isset($subjectsFacetMap[$subjKey])) {
                $subjectsFacetMap[$subjKey] = ['key' => $subjKey, 'name' => $subjName, 'count' => 0];
            }

            if (!$taxCtx['has_subtopic_mapping']) {
                $unmappedSubtopicCount++;
            }

            $lessonPub = (((string) ($lessonObj->status ?? '') === 'published') || $allowPreview);
            $coursePub = (((string) ($courseObj->status ?? '') === 'published') || $allowPreview);
            $isSourceUnavailable = (!$lessonPub || !$coursePub);

            $uSource = (string) ($uState['source'] ?? 'lesson_self_report');
            $hasPubExploration = ($this->courseRepo->getValidatedLessonExplorationConfig($lid, $taxCtx['lesson_meta'], $allowPreview) !== null);

            $itemKey = 'rev_unclear_l_' . $lid;
            $retArgs = $buildReturnParams($itemKey);
            $baseLessonUrl = site_url('/dashboard/courses/lesson/' . $lid);
            $openUrl = null;
            if (!$isSourceUnavailable) {
                if ($hasPubExploration && strpos($uSource, 'exploration_reflection') === 0) {
                    $openUrl = add_query_arg(array_merge(['tab' => 'explore'], $retArgs), $baseLessonUrl);
                } else {
                    $openUrl = add_query_arg($retArgs, $baseLessonUrl);
                }
            }

            $reasonBadge = (strpos($uSource, 'exploration_reflection') === 0)
                ? 'Still unclear · Predict & Explore'
                : 'Still unclear · Self-reported';
            $reasonText = !empty($uState['reason_label'])
                ? (string) $uState['reason_label'] . '.'
                : 'You explicitly marked this concept Still unclear.';

            $conceptTitle = $taxCtx['has_subtopic_mapping']
                ? ($taxCtx['sub_topic_name'] . ' — ' . $lessonTitle)
                : $lessonTitle;

            $allItems[] = [
                'item_key'              => $itemKey,
                'canonical_key'         => 'unclear:' . $lid,
                'category'              => 'unclear',
                'reason_type'           => 'unclear',
                'reason_badge'          => $reasonBadge,
                'reason_text'           => $reasonText,
                'understanding_state'   => 'still_unclear',
                'understanding_source'  => $uSource,
                'comparison_choice'     => $uState['comparison_choice'] ?? null,
                'title'                 => $conceptTitle,
                'note'                  => $uState['note'] ?? null,
                'lesson_id'             => $lid,
                'lesson_title'          => $lessonTitle,
                'course_id'             => $cid,
                'course_title'          => (string) ($courseObj->title ?? ''),
                'section_id'            => $secId,
                'chapter_title'         => $taxCtx['chapter_title'],
                'subject_key'           => $subjKey,
                'subject_name'          => $subjName,
                'sub_topic_name'        => $taxCtx['sub_topic_name'],
                'has_subtopic_mapping'  => $taxCtx['has_subtopic_mapping'],
                'granularity_level'     => $taxCtx['has_subtopic_mapping'] ? 'subtopic' : 'lesson',
                'source_status'         => $isSourceUnavailable ? 'unavailable' : 'available',
                'source_status_message' => $isSourceUnavailable
                    ? 'This concept lesson is currently unavailable. Your personal understanding marker is preserved.'
                    : '',
                'is_source_unavailable' => $isSourceUnavailable,
                'can_open'              => !$isSourceUnavailable,
                'open_url'              => $openUrl,
                'open_label'            => ($hasPubExploration && strpos($uSource, 'exploration_reflection') === 0)
                    ? 'Revisit Predict & Explore →'
                    : 'Revisit concept lesson →',
                'can_update_understanding' => !$isParentCaller,
                'updated_at'            => (string) ($uState['updated_at'] ?? ($uRow['updated_at'] ?? '')),
            ];
            $subjectsFacetMap[$subjKey]['count']++;
        }

        // ---------------------------------------------------------------------
        // 3. CHECKS TO REVISIT (`wp_cnm_checkpoint_attempts` + `ReviewQueueRepository`)
        // ---------------------------------------------------------------------
        $rqByCheckpointId = [];
        $rqRepo = function_exists('cnm_app')
            ? cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class)
            : \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Database\ReviewQueueRepository::class);
        if ($rqRepo) {
            $wpdb->last_error = '';
            $rqData = $rqRepo->getItemsForStudent($studentId, false);
            if (!empty($wpdb->last_error)) {
                throw new \RuntimeException('Database error loading revision schedule items: ' . $wpdb->last_error);
            }
            foreach ($rqData['items'] ?? [] as $rqItem) {
                $uid = (string) ($rqItem['item_uid'] ?? '');
                if (preg_match('/^rq_chk_(\d+)_(\d+)_q(\d+)/', $uid, $rqMatch)) {
                    if ((int) $rqMatch[1] === $studentId) {
                        $rqChkId = (int) $rqMatch[2];
                        if (!isset($rqByCheckpointId[$rqChkId])) {
                            $rqByCheckpointId[$rqChkId] = [];
                        }
                        $rqByCheckpointId[$rqChkId][] = $rqItem;
                    }
                }
            }
        }

        $chkGroups = $this->getCheckpointRepo()->getCompletedReconnectCheckpointsForRevisit($studentId);
        $chkLessonIds = array_filter(array_map(static fn(array $cg): int => (int) ($cg['lesson_id'] ?? 0), $chkGroups));
        $chkSectionIds = array_filter(array_map(static fn(array $cg): int => (int) ($cg['section_id'] ?? 0), $chkGroups));
        if (!empty($chkLessonIds)) {
            $revisitPreloadedMeta['lesson'] += \CNM\Dashboard\Database\EntityMetaRepository::getMany('lesson', $chkLessonIds);
        }
        if (!empty($chkSectionIds)) {
            $revisitPreloadedMeta['section'] += \CNM\Dashboard\Database\EntityMetaRepository::getMany('section', $chkSectionIds);
        }
        foreach ($chkGroups as $cg) {
            $chkId = (int) ($cg['checkpoint_id'] ?? 0);
            $cid = (int) ($cg['course_id'] ?? 0);
            $lid = (int) ($cg['lesson_id'] ?? 0);
            if ($chkId <= 0 || $cid <= 0 || !isset($entitledCoursesById[$cid])) {
                continue;
            }
            $courseObj = $entitledCoursesById[$cid];

            $firstAtt = $cg['first_attempt'] ?? [];
            $firstIncorrect = (int) ($firstAtt['incorrect_count'] ?? 0);
            $firstUnattempted = (int) ($firstAtt['unattempted_count'] ?? 0);
            $firstPassed = !empty($firstAtt['is_passed']);
            $linkedRqItems = $rqByCheckpointId[$chkId] ?? [];

            $needsRevisit = ($firstIncorrect > 0 || $firstUnattempted > 0 || !$firstPassed || !empty($linkedRqItems));
            if (!$needsRevisit) {
                continue;
            }

            $secId = (int) ($cg['section_id'] ?? 0);
            $secTitle = (string) ($cg['section_title'] ?? '');
            $lessonTitle = trim((string) ($cg['lesson_title'] ?? ('Lesson #' . $lid)));
            $taxCtx = $this->resolveRevisitTaxonomyContext($cid, $courseObj, $lid, $lessonTitle, $secId, $secTitle, $revisitPreloadedMeta);
            $subjKey = $taxCtx['subject_key'];
            $subjName = $taxCtx['subject_name'];
            if (!isset($subjectsFacetMap[$subjKey])) {
                $subjectsFacetMap[$subjKey] = ['key' => $subjKey, 'name' => $subjName, 'count' => 0];
            }

            $lessonPub = ($lid > 0 && ((string) ($cg['lesson_status'] ?? '') === 'published' || $allowPreview));
            $coursePub = (((string) ($courseObj->status ?? '') === 'published') || $allowPreview);
            $chkPub = (((string) ($cg['checkpoint_status'] ?? '') === 'published') || $allowPreview);
            $isSourceUnavailable = (!$lessonPub || !$coursePub || !$chkPub);

            $scope = (string) ($cg['scope'] ?? 'lesson');
            $chkTitle = trim((string) ($cg['checkpoint_title'] ?? ''));
            if ($chkTitle === '') {
                $chkTitle = ($scope === 'chapter' ? 'Chapter Check: ' : 'Concept Check: ') . $lessonTitle;
            }

            $revisionSchedule = [
                'is_scheduled'              => false,
                'next_review_date'          => null,
                'relative_label'            => null,
                'is_overdue'                => false,
                'is_today'                  => false,
                'interval_days'             => null,
                'scheduled_questions_count' => 0,
            ];
            if (!empty($linkedRqItems)) {
                $earliestRq = $linkedRqItems[0];
                $revisionSchedule = [
                    'is_scheduled'              => true,
                    'next_review_date'          => (string) ($earliestRq['next_review_date'] ?? ''),
                    'relative_label'            => (string) ($earliestRq['relative_label'] ?? ''),
                    'is_overdue'                => !empty($earliestRq['is_overdue']),
                    'is_today'                  => !empty($earliestRq['is_today']),
                    'interval_days'             => (int) ($earliestRq['interval_days'] ?? 1),
                    'scheduled_questions_count' => count($linkedRqItems),
                ];
            }

            $missedTotal = $firstIncorrect + $firstUnattempted;
            $reasonParts = [];
            if ($missedTotal > 0) {
                $reasonParts[] = sprintf(
                    'Recorded first attempt had %d %s (%d/%d correct)',
                    $missedTotal,
                    $missedTotal === 1 ? 'question to revisit' : 'questions to revisit',
                    (int) ($firstAtt['correct_count'] ?? 0),
                    (int) ($firstAtt['total_questions'] ?? 0)
                );
            } elseif (!$firstPassed) {
                $reasonParts[] = sprintf(
                    'Recorded first attempt scored %s%% (below %s%% threshold)',
                    (string) ($firstAtt['score_percentage'] ?? 0),
                    (string) ($firstAtt['passing_percentage'] ?? 70)
                );
            }
            if ($revisionSchedule['is_scheduled'] && !empty($revisionSchedule['relative_label'])) {
                $reasonParts[] = 'Revision Queue: ' . $revisionSchedule['relative_label'];
            }
            $reasonText = implode(' · ', $reasonParts) . '.';

            $itemKey = 'rev_check_chk_' . $chkId;
            $retArgs = $buildReturnParams($itemKey);
            $openUrl = null;
            if (!$isSourceUnavailable) {
                $chkUrlArgs = array_merge([
                    'tab'     => 'checkpoint',
                    'attempt' => (string) ((int) ($firstAtt['attempt_number'] ?? 1)),
                ], $retArgs);
                if ($scope === 'chapter') {
                    $chkUrlArgs['scope'] = 'chapter';
                }
                $baseLessonUrl = site_url('/dashboard/courses/lesson/' . $lid);
                $openUrl = add_query_arg($chkUrlArgs, $baseLessonUrl);
                if (!empty($cg['first_missed_question_id'])) {
                    $openUrl .= '#checkpoint-q-' . (int) $cg['first_missed_question_id'];
                }
            }

            $allItems[] = [
                'item_key'                 => $itemKey,
                'canonical_key'            => 'chk:' . $chkId,
                'category'                 => 'checks',
                'reason_type'              => 'checks',
                'reason_badge'             => $scope === 'chapter' ? 'Check to revisit · Chapter Check' : 'Check to revisit · Concept Check',
                'reason_text'              => $reasonText,
                'checkpoint_id'            => $chkId,
                'checkpoint_scope'         => $scope,
                'title'                    => $chkTitle,
                'lesson_id'                => $lid,
                'lesson_title'             => $lessonTitle,
                'course_id'                => $cid,
                'course_title'             => (string) ($courseObj->title ?? ''),
                'section_id'               => $secId,
                'chapter_title'            => $taxCtx['chapter_title'],
                'subject_key'              => $subjKey,
                'subject_name'             => $subjName,
                'sub_topic_name'           => $taxCtx['sub_topic_name'],
                'first_attempt'            => $firstAtt,
                'missed_questions_count'   => $missedTotal,
                'first_missed_question_id' => $cg['first_missed_question_id'] ?? null,
                'practice_retries_count'   => (int) ($cg['practice_retries_count'] ?? 0),
                'latest_practice_retry'    => $cg['latest_practice_retry'] ?? null,
                'revision_schedule'        => $revisionSchedule,
                'source_status'            => $isSourceUnavailable ? 'unavailable' : 'available',
                'source_status_message'    => $isSourceUnavailable
                    ? 'This check or lesson is currently unavailable. Your recorded attempt summary is preserved.'
                    : '',
                'is_source_unavailable'    => $isSourceUnavailable,
                'can_open'                 => !$isSourceUnavailable,
                'open_url'                 => $openUrl,
                'open_label'               => 'Open recorded feedback →',
                'updated_at'               => (string) ($cg['updated_at'] ?? ''),
            ];
            $subjectsFacetMap[$subjKey]['count']++;
        }

        // Sort items deterministically by updated_at DESC, then item_key ASC
        usort($allItems, function (array $a, array $b): int {
            $ta = (string) ($a['updated_at'] ?? '');
            $tb = (string) ($b['updated_at'] ?? '');
            if ($ta !== $tb) {
                return strcmp($tb, $ta);
            }
            return strcmp((string) ($a['item_key'] ?? ''), (string) ($b['item_key'] ?? ''));
        });

        $unfilteredCategoryCounts = [
            'all'     => count($allItems),
            'saved'   => 0,
            'unclear' => 0,
            'checks'  => 0,
        ];
        $subjectScopedCategoryCounts = [
            'all'     => 0,
            'saved'   => 0,
            'unclear' => 0,
            'checks'  => 0,
        ];
        $filteredItems = [];
        $unavailableItemsCount = 0;

        foreach ($allItems as $item) {
            $cat = (string) ($item['category'] ?? 'saved');
            if (isset($unfilteredCategoryCounts[$cat])) {
                $unfilteredCategoryCounts[$cat]++;
            }
            if (!empty($item['is_source_unavailable'])) {
                $unavailableItemsCount++;
            }

            $matchesSubject = ($activeSubject === 'all' || ($item['subject_key'] ?? '') === $activeSubject);
            if ($matchesSubject) {
                $subjectScopedCategoryCounts['all']++;
                if (isset($subjectScopedCategoryCounts[$cat])) {
                    $subjectScopedCategoryCounts[$cat]++;
                }
                if ($activeCategory === 'all' || $cat === $activeCategory) {
                    $filteredItems[] = $item;
                }
            }
        }

        $subjectsList = array_values($subjectsFacetMap);
        usort($subjectsList, function (array $a, array $b): int {
            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        $totalUnfiltered = count($allItems);
        $filteredCount = count($filteredItems);
        $hasActiveFilters = ($activeCategory !== 'all' || $activeSubject !== 'all');

        $revisitState = 'ready';
        if ($totalUnfiltered === 0) {
            $revisitState = 'empty_list';
        } elseif ($filteredCount === 0) {
            $revisitState = 'no_matches';
        }

        $curriculumGranularityNote = null;
        if ($unmappedSubtopicCount > 0) {
            $curriculumGranularityNote = 'Some self-reported concepts are currently tracked at lesson granularity until subtopic curriculum IDs are populated.';
        }

        return [
            'state'                       => $revisitState,
            'items'                       => $filteredItems,
            'all_items'                   => $allItems,
            'subjects'                    => $subjectsList,
            'category_counts'             => $subjectScopedCategoryCounts,
            'unfiltered_category_counts'  => $unfilteredCategoryCounts,
            'total_unfiltered'            => $totalUnfiltered,
            'filtered_count'              => $filteredCount,
            'unavailable_items_count'     => $unavailableItemsCount,
            'active_filters'              => [
                'category' => $activeCategory,
                'subject'  => $activeSubject,
            ],
            'has_active_filters'          => $hasActiveFilters,
            'is_parent_viewer'            => $isParentCaller,
            'curriculum_granularity_note' => $curriculumGranularityNote,
        ];
    }

    /**
     * REST GET /courses/revisit
     * Returns the student's authoritative RECONNECT My Revisit List payload filtered by category and subject.
     */
    public function getRevisitList(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (!$this->authorizeCaller($currentUserId, $targetStudentId, 'read')) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Forbidden: Unauthorized student access.',
            ], 403);
        }

        $allowPreview = $this->isAdminPreviewRequested($request);
        $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
            ? cnm_evaluate_subtool_access($targetStudentId, 'reconnect', 'reconnect_library_preview', false)
            : ['allowed' => false];
        $hasReconnectEntitlement = $allowPreview
            || $this->entitlementRepo->hasAccess($targetStudentId, 'reconnect')
            || !empty($subtoolAccess['allowed']);

        if (!$hasReconnectEntitlement) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Forbidden: Active RECONNECT product entitlement required.',
            ], 403);
        }

        $params = $this->extractRevisitQueryParams($request);
        $isParent = $this->isParentCaller($currentUserId, $targetStudentId);

        try {
            $revisitPayload = $this->buildStudentRevisitListPayload($targetStudentId, $params, $allowPreview, $isParent);
            return new WP_REST_Response([
                'success'    => true,
                'student_id' => $targetStudentId,
                'revisit'    => $revisitPayload,
            ], 200);
        } catch (\Throwable $e) {
            $correlationId = 'err_' . substr(md5(uniqid('rev_get_', true)), 0, 12);
            error_log("CNM [{$correlationId}] Revisit List Query Error: " . $e->getMessage());
            return new WP_REST_Response([
                'error'          => 'query_failure',
                'state'          => 'query_failure',
                'message'        => 'My Revisit List could not be loaded right now. Please retry.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Web GET /dashboard/courses/revisit (and /dashboard/courses?view=revisit)
     * Renders RECONNECT v1 Slice 5B — My Revisit List within the shared RECONNECT shell.
     */
    public function showRevisitListWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }

        $studentId = $this->resolveWebTargetStudentId($currentUserId);
        if (!$this->authorizeCaller($currentUserId, $studentId, 'read')) {
            wp_die('Forbidden: Unauthorized student workspace access.', 'Access Denied', ['response' => 403]);
        }

        $allowPreview = $this->isAdminPreviewRequested();
        $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
            ? cnm_evaluate_subtool_access($studentId, 'reconnect', 'reconnect_library_preview', false)
            : ['allowed' => false];
        $hasReconnectEntitlement = $allowPreview
            || $this->entitlementRepo->hasAccess($studentId, 'reconnect')
            || !empty($subtoolAccess['allowed']);

        if (!$hasReconnectEntitlement) {
            wp_die('You do not have an active RECONNECT entitlement to access My Revisit List.', 'Access Denied', ['response' => 403]);
        }

        $courses = [];
        try {
            $courses = $this->courseRepo->getAccessibleCourses($studentId);
        } catch (\Throwable $e) {
            $courses = [];
        }

        $queryParams = is_array($_GET) ? $_GET : [];
        $isParent = $this->isParentCaller($currentUserId, $studentId);
        $revisitStatus = 'ok';

        $rawInitCat = isset($queryParams['category']) && is_string($queryParams['category'])
            ? strtolower(trim(sanitize_key($queryParams['category'])))
            : (isset($queryParams['rev_category']) && is_string($queryParams['rev_category'])
                ? strtolower(trim(sanitize_key($queryParams['rev_category'])))
                : 'all');
        if (!in_array($rawInitCat, ['all', 'saved', 'unclear', 'checks'], true)) {
            $rawInitCat = 'all';
        }
        $rawInitSubj = isset($queryParams['subject']) && is_string($queryParams['subject'])
            ? strtolower(trim(sanitize_text_field($queryParams['subject'])))
            : (isset($queryParams['rev_subject']) && is_string($queryParams['rev_subject'])
                ? strtolower(trim(sanitize_text_field($queryParams['rev_subject'])))
                : 'all');
        if ($rawInitSubj === '' || !preg_match('/^[a-z0-9_\-]+$/', $rawInitSubj)) {
            $rawInitSubj = 'all';
        }

        $revisitPayload = [
            'state'                       => 'query_failure',
            'items'                       => [],
            'all_items'                   => [],
            'subjects'                    => [],
            'category_counts'             => ['all' => 0, 'saved' => 0, 'unclear' => 0, 'checks' => 0],
            'unfiltered_category_counts'  => ['all' => 0, 'saved' => 0, 'unclear' => 0, 'checks' => 0],
            'total_unfiltered'            => 0,
            'filtered_count'              => 0,
            'unavailable_items_count'     => 0,
            'active_filters'              => [
                'category' => $rawInitCat,
                'subject'  => $rawInitSubj,
            ],
            'has_active_filters'          => ($rawInitCat !== 'all' || $rawInitSubj !== 'all'),
            'is_parent_viewer'            => $isParent,
            'curriculum_granularity_note' => null,
        ];

        try {
            $revisitPayload = $this->buildStudentRevisitListPayload($studentId, $queryParams, $allowPreview, $isParent);
        } catch (\Throwable $e) {
            $revisitStatus = 'query_failure';
        }

        $restoredItemKey = '';
        if (!empty($queryParams['item']) && is_string($queryParams['item'])) {
            $cand = trim(sanitize_text_field($queryParams['item']));
            if (preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cand)) {
                $restoredItemKey = $cand;
            }
        } elseif (!empty($queryParams['rev_item']) && is_string($queryParams['rev_item'])) {
            $cand = trim(sanitize_text_field($queryParams['rev_item']));
            if (preg_match('/^[a-zA-Z0-9_\-]{1,120}$/', $cand)) {
                $restoredItemKey = $cand;
            }
        }

        $firstCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
        $chapterMapUrl = $firstCourseId > 0
            ? site_url('/dashboard/courses/' . $firstCourseId)
            : site_url('/dashboard/courses');

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        echo $this->view->render('courses/revisit', [
            'title'                     => 'My Revisit List · CNM RECONNECT',
            'breadcrumb'                => 'Workspace / RECONNECT / My Revisit List',
            'context'                   => 'reconnect',
            'active_target'             => 'revisit',
            'chapter_map_url'           => $chapterMapUrl,
            'courses'                   => $courses,
            'revisit'                   => $revisitPayload,
            'revisit_status'            => $revisitStatus,
            'restored_item_key'         => $restoredItemKey,
            'has_reconnect_entitlement' => $hasReconnectEntitlement,
            'isParentViewer'            => $isParent,
            'isAdminPreview'            => $allowPreview,
            'studentId'                 => $studentId,
            'app_css_url'               => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'                => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }

    public function showDoubtsWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_die('Unauthorized: Login required.', 'Unauthorized', ['response' => 401]);
        }

        $studentId = $this->resolveWebTargetStudentId($currentUserId);
        if (!$this->authorizeCaller($currentUserId, $studentId, 'read')) {
            wp_die('Forbidden: Unauthorized student workspace access.', 'Access Denied', ['response' => 403]);
        }

        $isParent = $this->isParentCaller($currentUserId, $studentId);
        $allowPreview = $this->isAdminPreviewRequested();
        $hasReconnectEntitlement = $allowPreview
            || $this->entitlementRepo->hasAccess($studentId, 'reconnect')
            || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');

        if (!$hasReconnectEntitlement) {
            wp_die('You do not have an active RECONNECT entitlement to access Concept Doubts.', 'Access Denied', ['response' => 403]);
        }

        $courses = [];
        $selectableLessons = [];
        try {
            $allCourses = $this->courseRepo->getAccessibleCourses($studentId);
            foreach ($allCourses as $c) {
                if (($c['product_code'] ?? 'reconnect') === 'reconnect' && ($c['status'] ?? '') === 'published') {
                    $courses[] = $c;
                }
            }
            if (empty($courses) && !empty($allCourses)) {
                $courses = $allCourses;
            }
            foreach ($courses as $c) {
                $cid = (int) ($c['id'] ?? 0);
                if ($cid > 0) {
                    try {
                        $tree = $this->courseRepo->getCourseForStudent($cid, $studentId);
                        if (!empty($tree['sections'])) {
                            foreach ($tree['sections'] as $sec) {
                                if (!empty($sec['lessons'])) {
                                    foreach ($sec['lessons'] as $les) {
                                        if (($les['status'] ?? '') === 'published') {
                                            $selectableLessons[] = [
                                                'course_id'    => $cid,
                                                'course_title' => (string) ($c['title'] ?? ''),
                                                'lesson_id'    => (int) $les['id'],
                                                'lesson_title' => (string) ($les['title'] ?? ''),
                                            ];
                                        }
                                    }
                                }
                            }
                        }
                    } catch (\Throwable $e) {}
                }
            }
        } catch (\Throwable $e) {
            $courses = [];
            $selectableLessons = [];
        }

        $doubtRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\DoubtRepository::class) : null;
        $doubts = [];
        $totalDoubtsCount = 0;
        $openDoubtsCount = 0;
        $answeredDoubtsCount = 0;
        $resolvedDoubtsCount = 0;
        $statusFilter = !empty($_GET['status']) ? sanitize_key($_GET['status']) : '';

        if ($doubtRepo) {
            try {
                $allDoubts = $doubtRepo->getDoubtsForStudent($studentId, ['doubt_type' => 'conceptual'], 100);
                $totalDoubtsCount = count($allDoubts);
                foreach ($allDoubts as $d) {
                    $st = strtolower((string) ($d['status'] ?? 'open'));
                    if (in_array($st, ['resolved', 'closed'], true)) {
                        $resolvedDoubtsCount++;
                    } elseif ($st === 'answered') {
                        $answeredDoubtsCount++;
                    } else {
                        $openDoubtsCount++;
                    }
                }
                if ($statusFilter && in_array($statusFilter, ['open', 'answered', 'resolved', 'reopened'], true)) {
                    $doubts = array_values(array_filter($allDoubts, function($d) use ($statusFilter) {
                        return strtolower((string) ($d['status'] ?? '')) === $statusFilter;
                    }));
                } else {
                    $doubts = $allDoubts;
                }
            } catch (\Throwable $e) {
                $doubts = [];
            }
        }

        $parentSummary = null;
        if ($isParent && $doubtRepo && method_exists($doubtRepo, 'getParentSafeSummaryForStudent')) {
            try {
                $parentSummary = $doubtRepo->getParentSafeSummaryForStudent($studentId);
            } catch (\Throwable $e) {
                $parentSummary = null;
            }
        }

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        echo $this->view->render('courses/doubts', [
            'title'               => 'Concept Doubts — CNM RECONNECT',
            'breadcrumb'          => 'Workspace / Learn / Concept Doubts',
            'context'             => 'reconnect',
            'active_target'       => 'doubts',
            'studentId'           => $studentId,
            'currentUserId'       => $currentUserId,
            'isParentViewer'      => $isParent,
            'isParentReadOnly'    => $isParent,
            'courses'             => $courses,
            'selectableLessons'   => $selectableLessons,
            'doubts'              => $isParent ? [] : $doubts,
            'totalDoubtsCount'    => $totalDoubtsCount,
            'openDoubtsCount'     => $openDoubtsCount,
            'answeredDoubtsCount' => $answeredDoubtsCount,
            'resolvedDoubtsCount' => $resolvedDoubtsCount,
            'activeStatusFilter'  => $statusFilter ?: 'all',
            'parentSummary'       => $parentSummary,
            'app_css_url'         => $assets ? $assets->getStyleUrl('css/app.css') : '',
            'app_js_url'          => $assets ? $assets->getScriptUrl('js/app.js') : '',
        ], 'layouts/student-shell');
    }
}