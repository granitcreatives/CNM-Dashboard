<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reconnect;

use CNM\Dashboard\Services\Reconnect\ReconnectAuthoringService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use Throwable;
use InvalidArgumentException;

/**
 * RECONNECT Authoring Pipeline Controller
 *
 * Provides capability-guarded admin authoring endpoints, strict RBAC isolation,
 * CSRF nonce validation on mutations, and payload-bound idempotent action_id replay.
 */
class ReconnectAuthoringController {
    protected ReconnectAuthoringService $authoringService;
    protected CourseRepository $courseRepo;
    protected CheckpointRepository $checkpointRepo;
    protected AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ReconnectAuthoringService $authoringService,
        CourseRepository $courseRepo,
        CheckpointRepository $checkpointRepo,
        AuthorizationService $auth,
        ?View $view = null
    ) {
        $this->authoringService = $authoringService;
        $this->courseRepo       = $courseRepo;
        $this->checkpointRepo   = $checkpointRepo;
        $this->auth             = $auth;
        $this->view             = $view;
    }

    /**
     * Permission callback helper for WordPress REST API routing.
     *
     * @param WP_REST_Request $request
     * @return true|WP_Error
     */
    public function checkRestPermission(WP_REST_Request $request) {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_Error(
                'rest_not_logged_in',
                'Login required to access RECONNECT Authoring Pipeline.',
                ['status' => 401]
            );
        }

        if (!AuthorizationService::canManageCurriculum() && !current_user_can('cnm_manage_settings')) {
            return new WP_Error(
                'rest_forbidden',
                'Curriculum management privileges required for RECONNECT Authoring.',
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * RBAC & CSRF nonce verification helper for REST requests.
     * Returns null if authorized, or WP_REST_Response with 401/403.
     *
     * @param WP_REST_Request|null $request
     * @param bool $isMutation
     * @return WP_REST_Response|null
     */
    public function verifyAdminAccess(?WP_REST_Request $request = null, bool $isMutation = false): ?WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'unauthorized',
                'message' => 'Login required to access RECONNECT Authoring Pipeline.',
            ], 401);
        }

        if (!AuthorizationService::canManageCurriculum() && !current_user_can('cnm_manage_settings')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Curriculum management privileges required for RECONNECT Authoring.',
            ], 403);
        }

        if ($isMutation && $request !== null) {
            $nonce = $request->get_header('x-wp-nonce')
                ?: $request->get_header('x_wp_nonce')
                ?: $request->get_param('_wpnonce');

            if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
                return new WP_REST_Response([
                    'success' => false,
                    'error'   => 'invalid_nonce',
                    'message' => 'CSRF nonce verification failed.',
                ], 403);
            }
        }

        return null;
    }

    /**
     * Extract retry-stable action identity from headers or parameters.
     *
     * @param WP_REST_Request $request
     * @return string
     */
    protected function getActionId(WP_REST_Request $request): string {
        $headerKey = $request->get_header('x-action-id')
            ?: $request->get_header('x_action_id')
            ?: $request->get_header('idempotency-key')
            ?: $request->get_header('idempotency_key');

        if (!empty($headerKey)) {
            return sanitize_text_field((string) $headerKey);
        }

        $param = $request->get_param('action_id') ?: $request->get_param('idempotency_key');
        if (!empty($param)) {
            return sanitize_text_field((string) $param);
        }

        return '';
    }

    /**
     * Extract lesson ID safely from request parameter or route regex fallback.
     *
     * @param WP_REST_Request $request
     * @return int
     */
    protected function getLessonIdParam(WP_REST_Request $request): int {
        $id = (int) $request->get_param('id');
        if ($id <= 0) {
            $route = (string) $request->get_route();
            if (preg_match('#/(?:lessons|preview-data)/(\d+)#', $route, $m)) {
                $id = (int) $m[1];
            }
        }
        return $id;
    }

    /**
     * Compute payload hash to bind action_id to a specific operation and payload.
     *
     * @param WP_REST_Request $request
     * @return string
     */
    protected function getPayloadHash(WP_REST_Request $request): string {
        $params = $request->get_params();
        unset($params['action_id'], $params['idempotency_key'], $params['_wpnonce']);
        return md5($request->get_method() . '|' . $request->get_route() . '|' . json_encode($params));
    }

    /**
     * Look up cached idempotent mutation response with payload hash verification.
     * Returns 409 Conflict if action_id is reused with different parameters.
     *
     * @param string $actionId
     * @param string $currentPayloadHash
     * @return WP_REST_Response|null
     */
    protected function getReplayedResponse(string $actionId, string $currentPayloadHash): ?WP_REST_Response {
        if ($actionId === '') {
            return null;
        }

        $userId = get_current_user_id();
        $cacheKey = 'cnm_rec_act_' . md5($userId . '_' . $actionId);
        $cached = get_transient($cacheKey);

        if ($cached && is_array($cached) && isset($cached['status'], $cached['data'])) {
            $cachedHash = (string) ($cached['payload_hash'] ?? '');
            if ($cachedHash !== '' && $cachedHash !== $currentPayloadHash) {
                return new WP_REST_Response([
                    'success'  => false,
                    'error'    => 'action_id_conflict',
                    'message'  => "Action ID '{$actionId}' already bound to a different request.",
                    'conflict' => true,
                ], 409);
            }

            $data = $cached['data'];
            if (is_array($data)) {
                $data['idempotent_replay'] = true;
            }
            $response = new WP_REST_Response($data, (int) $cached['status']);
            $response->header('X-Idempotent-Replay', 'true');
            return $response;
        }

        return null;
    }

    /**
     * Record completed mutation response for idempotent replay.
     * Never caches 4xx or 5xx responses (never caches 422).
     *
     * @param string $actionId
     * @param string $payloadHash
     * @param WP_REST_Response $response
     * @return WP_REST_Response
     */
    protected function recordIdempotentResponse(string $actionId, string $payloadHash, WP_REST_Response $response): WP_REST_Response {
        $status = $response->get_status();
        if ($actionId === '' || $status < 200 || $status >= 300) {
            return $response;
        }

        $userId = get_current_user_id();
        $cacheKey = 'cnm_rec_act_' . md5($userId . '_' . $actionId);
        set_transient($cacheKey, [
            'status'       => $status,
            'payload_hash' => $payloadHash,
            'data'         => $response->get_data(),
        ], 3600);

        return $response;
    }

    /**
     * Web Page: Render RECONNECT Authoring Pipeline admin dashboard.
     */
    public function index(): void {
        if (!is_user_logged_in()) {
            wp_safe_redirect(site_url('/login'));
            exit;
        }

        if (!AuthorizationService::canManageCurriculum() && !current_user_can('cnm_manage_settings')) {
            wp_die('Access denied: Curriculum management privileges required for RECONNECT Authoring.', 'Forbidden', ['response' => 403]);
        }

        $tree = $this->authoringService->getAuthoringTree();
        $taxonomy = $this->authoringService->getAcademicTaxonomyTree();

        echo cnm_view('admin/reconnect/authoring-pipeline', [
            'tree'     => $tree,
            'taxonomy' => $taxonomy,
            'title'    => 'RECONNECT — Authoring Pipeline & Metadata Management',
        ]);
        exit;
    }

    /**
     * Web Page: Render student preview mode.
     */
    public function preview(): void {
        if (!is_user_logged_in()) {
            wp_safe_redirect(site_url('/login'));
            exit;
        }

        if (!AuthorizationService::canManageCurriculum() && !current_user_can('cnm_manage_settings')) {
            wp_die('Access denied: Curriculum management privileges required for preview.', 'Forbidden', ['response' => 403]);
        }

        $lessonId = isset($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : 0;
        if ($lessonId <= 0) {
            $lessonId = isset($_SERVER['REQUEST_URI']) && preg_match('#/preview/(\d+)#', $_SERVER['REQUEST_URI'], $m) ? (int) $m[1] : 0;
        }

        $authoring = $lessonId > 0 ? $this->authoringService->getLessonAuthoringData($lessonId) : null;
        if (!$authoring) {
            wp_die('Lesson not found for preview.', 'Not Found', ['response' => 404]);
        }

        $simulateEntitled = !isset($_GET['simulate']) || $_GET['simulate'] !== 'unentitled';
        $previewData = $this->authoringService->getStudentPreviewPayload($lessonId, get_current_user_id(), $simulateEntitled);

        echo cnm_view('admin/reconnect/authoring-pipeline', [
            'tree'         => $this->authoringService->getAuthoringTree(),
            'taxonomy'     => $this->authoringService->getAcademicTaxonomyTree(),
            'activeLesson' => $authoring,
            'previewData'  => $previewData,
            'isPreview'    => true,
            'title'        => 'Preview — ' . esc_html($authoring['title']),
        ]);
        exit;
    }

    /**
     * REST: List all RECONNECT courses & lessons tree with status.
     */
    public function listLessons(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        return new WP_REST_Response([
            'success' => true,
            'tree'    => $this->authoringService->getAuthoringTree(),
        ], 200);
    }

    /**
     * REST: Get complete authoring details for a lesson.
     */
    public function getLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        $lessonId = $this->getLessonIdParam($request);
        if ($lessonId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid lesson ID.'], 400);
        }

        $data = $this->authoringService->getLessonAuthoringData($lessonId);
        if (!$data) {
            return new WP_REST_Response(['success' => false, 'error' => 'Lesson not found in RECONNECT.'], 404);
        }

        return new WP_REST_Response(['success' => true, 'lesson' => $data], 200);
    }

    /**
     * REST: Create a new RECONNECT lesson.
     */
    public function createLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $params = $request->get_json_params() ?: $request->get_body_params();

        try {
            $lessonId = $this->authoringService->createLesson($params);
            $lesson = $this->authoringService->getLessonAuthoringData($lessonId);
            $response = new WP_REST_Response([
                'success'   => true,
                'message'   => 'RECONNECT lesson created successfully.',
                'lesson_id' => $lessonId,
                'lesson'    => $lesson,
            ], 201);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['success' => false, 'error' => 'Failed to create lesson due to a server error.']);
        }
    }

    /**
     * REST: Update lesson core metadata, taxonomy, and linked practice.
     */
    public function updateLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        if ($lessonId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid lesson ID.'], 400);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();

        try {
            $updated = $this->authoringService->updateLesson($lessonId, $params);
            $lesson = $this->authoringService->getLessonAuthoringData($lessonId);
            $response = new WP_REST_Response([
                'success' => $updated,
                'message' => 'Lesson updated.',
                'lesson'  => $lesson,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['success' => false, 'error' => 'Failed to update lesson due to a server error.']);
        }
    }

    /**
     * REST: Save video URL and duration.
     */
    public function saveMedia(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        $videoUrl = trim((string) ($params['video_url'] ?? ''));
        $duration = (int) ($params['duration'] ?? 0);
        $updateData = [
            'video_url' => $videoUrl,
            'duration'  => $duration,
        ];
        if (isset($params['captions_url'])) {
            $updateData['captions_url'] = trim((string) $params['captions_url']);
        }

        try {
            $this->authoringService->updateLesson($lessonId, $updateData);
            $response = new WP_REST_Response([
                'success'      => true,
                'message'      => 'Media settings updated.',
                'video_url'    => $videoUrl,
                'duration'     => $duration,
                'captions_url' => $updateData['captions_url'] ?? '',
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Save captions URL.
     */
    public function saveCaptions(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        $captionsUrl = trim((string) ($params['captions_url'] ?? ''));

        try {
            $this->authoringService->updateLesson($lessonId, [
                'captions_url' => $captionsUrl,
            ]);
            $response = new WP_REST_Response([
                'success'      => true,
                'message'      => 'Captions updated.',
                'captions_url' => $captionsUrl,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Save concept visual with durable visual_id preserved across renames.
     */
    public function saveVisual(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        $title = trim((string) ($params['title'] ?? ''));
        $url   = trim((string) ($params['url'] ?? ''));
        if ($title === '' && $url === '') {
            return new WP_REST_Response(['success' => false, 'error' => 'Visual title or URL is required.'], 400);
        }

        try {
            $visual = $this->authoringService->saveVisual($lessonId, $params);
            $response = new WP_REST_Response([
                'success' => true,
                'message' => 'Visual saved.',
                'visual'  => $visual,
            ], 201);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Delete concept visual.
     */
    public function deleteVisual(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $visualId = (string) $request->get_param('visual_id');

        $deleted = $this->authoringService->deleteVisual($lessonId, $visualId);
        $response = new WP_REST_Response([
            'success'   => $deleted,
            'lesson_id' => $lessonId,
            'visual_id' => $visualId,
        ], $deleted ? 200 : 404);
        return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
    }

    /**
     * REST: Save formula cards with conditions, validity bounds, and durable formula_id.
     */
    public function saveFormulaCards(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();
        $cards = is_array($params['formula_cards'] ?? null) ? $params['formula_cards'] : [];

        try {
            $saved = $this->authoringService->saveFormulaCards($lessonId, $cards);
            $response = new WP_REST_Response([
                'success'       => true,
                'message'       => 'Formula cards saved with validity conditions.',
                'formula_cards' => $saved,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Save concept handbook sections.
     */
    public function saveHandbook(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        try {
            $handbook = $this->authoringService->saveHandbook($lessonId, $params);
            $response = new WP_REST_Response([
                'success'  => true,
                'message'  => 'Concept handbook sections saved.',
                'handbook' => $handbook,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Save Predict-Explore-Explain (PEE) specification.
     */
    public function savePeeSpec(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        try {
            $saved = $this->authoringService->savePeeSpec($lessonId, $params);
            $response = new WP_REST_Response([
                'success'  => true,
                'message'  => 'Predict-Explore-Explain specification saved.',
                'pee_spec' => $saved,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Save Concept Check checkpoint questions.
     */
    public function saveCheckpoint(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);
        $params = $request->get_json_params() ?: $request->get_body_params();

        try {
            $chk = $this->checkpointRepo->createOrUpdateCheckpoint($lessonId, $params, get_current_user_id());
            $response = new WP_REST_Response([
                'success'    => true,
                'message'    => 'Concept check checkpoint saved.',
                'checkpoint' => $chk,
            ], 200);
            return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * REST: Validate lesson against 6 publishing readiness gates.
     */
    public function validateLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        $lessonId = $this->getLessonIdParam($request);

        $validation = $this->authoringService->validateLesson($lessonId);
        return new WP_REST_Response([
            'success'    => true,
            'validation' => $validation,
        ], 200);
    }

    /**
     * REST: Publish lesson if 6 validation gates pass.
     * Hard-blocks incomplete lessons with 422 Unprocessable Entity (no force bypass).
     */
    public function publishLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);

        $res = $this->authoringService->publishLesson($lessonId);
        $statusCode = $res['success'] ? 200 : 422;
        $response = new WP_REST_Response($res, $statusCode);

        // Only cache 2xx successful publications for idempotent replay
        if ($statusCode === 200) {
            $this->recordIdempotentResponse($actionId, $payloadHash, $response);
        }

        return $response;
    }

    /**
     * REST: Unpublish lesson back to draft status.
     */
    public function unpublishLesson(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, true)) return $err;

        $actionId = $this->getActionId($request);
        $payloadHash = $this->getPayloadHash($request);
        if ($replayed = $this->getReplayedResponse($actionId, $payloadHash)) {
            return $replayed;
        }

        $lessonId = $this->getLessonIdParam($request);

        $res = $this->authoringService->unpublishLesson($lessonId);
        $response = new WP_REST_Response($res, 200);
        return $this->recordIdempotentResponse($actionId, $payloadHash, $response);
    }

    /**
     * REST: Get academic taxonomy (subjects, topics, subtopics).
     */
    public function getTaxonomy(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        return new WP_REST_Response([
            'success'  => true,
            'taxonomy' => $this->authoringService->getAcademicTaxonomyTree(),
        ], 200);
    }

    /**
     * REST: List candidate published REINFORCE lessons for canonical linking.
     */
    public function getPracticeCandidates(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        $subTopicId = (int) $request->get_param('sub_topic_id');

        $candidates = $this->authoringService->listPublishedPracticeCandidates($subTopicId > 0 ? $subTopicId : null);
        return new WP_REST_Response([
            'success'    => true,
            'candidates' => $candidates,
        ], 200);
    }

    /**
     * REST: Get student preview payload.
     */
    public function getPreviewData(WP_REST_Request $request): WP_REST_Response {
        if ($err = $this->verifyAdminAccess($request, false)) return $err;
        $lessonId = $this->getLessonIdParam($request);
        $simulateEntitled = $request->get_param('simulate') !== 'unentitled';

        try {
            $payload = $this->authoringService->getStudentPreviewPayload($lessonId, get_current_user_id(), $simulateEntitled);
            return new WP_REST_Response([
                'success' => true,
                'preview' => $payload,
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 404);
        }
    }
}
