<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * Base Abstract Controller for all future RISE, REWIRE, and REFOCUS tools.
 * Implements Save, Edit, Delete (Soft), Recovery, History, Last Updated, and Progress Tracking.
 */
abstract class AbstractUniversalToolController {
    protected UniversalToolRepository $repository;
    protected View $view;
    protected AuthorizationService $auth;

    /**
     * Constructor.
     *
     * @param UniversalToolRepository $repository
     * @param View                    $view
     * @param AuthorizationService    $auth
     */
    public function __construct(UniversalToolRepository $repository, View $view, AuthorizationService $auth) {
        $this->repository = $repository;
        $this->view = $view;
        $this->auth = $auth;
    }

    /**
     * Check if current user has access to target student's tool.
     *
     * @param int    $currentUserId
     * @param int    $targetUserId
     * @param string $toolType
     * @return bool
     */
    protected function checkAccess(int $currentUserId, int $targetUserId, string $toolType = ''): bool {
        if ($currentUserId === $targetUserId) {
            if (!$this->auth->hasRole('student')) {
                return false;
            }
            
            // Check dynamic product access permissions based on tool type name prefixes
            if (!empty($toolType)) {
                $toolType = strtolower($toolType);
                if (strpos($toolType, 'rise_') === 0 || in_array($toolType, ['brain_dump', 'fear_deconstructor', 'exam_readiness'], true)) {
                    if (!$this->auth->hasProductAccess('rise')) {
                        return false;
                    }
                } elseif (strpos($toolType, 'rewire_') === 0) {
                    if (!$this->auth->hasProductAccess('rewire')) {
                        return false;
                    }
                } elseif (strpos($toolType, 'refocus_') === 0) {
                    if (!$this->auth->hasProductAccess('refocus')) {
                        return false;
                    }
                }
            }
            return true;
        }
        return $this->auth->hasRole('administrator');
    }

    /**
     * GET REST API: Load the active current state of a tool.
     * Supports: Last Updated, Progress Tracking.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function loadState(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $toolType = sanitize_text_field($request->get_param('tool_type'));
        $toolKey = sanitize_text_field($request->get_param('tool_key') ?: 'default');

        if (empty($toolType)) {
            return new WP_REST_Response(['error' => 'Missing required parameter: tool_type.'], 400);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $state = $this->repository->getCurrentState($targetStudentId, $toolType, $toolKey);
            if (!$state) {
                return new WP_REST_Response([
                    'found' => false,
                    'message' => 'No active state found.'
                ], 200);
            }

            return new WP_REST_Response([
                'found'        => true,
                'id'           => (int) $state->id,
                'student_id'   => (int) $state->student_id,
                'tool_type'    => $state->tool_type,
                'tool_key'     => $state->tool_key,
                'status'       => $state->status,
                'progress'     => (float) $state->progress,
                'data'         => $state->data_decoded,
                'created_at'   => $state->created_at,
                'last_updated' => $state->updated_at
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST REST API: Save/Edit the current state AND append a historical snapshot.
     * Supports: Save, Edit, Last Updated, Progress Tracking.
     * Every save creates both the Current State and an append-only Historical Snapshot.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveState(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $toolType = isset($params['tool_type']) ? sanitize_text_field($params['tool_type']) : '';
        $toolKey = isset($params['tool_key']) ? sanitize_text_field($params['tool_key']) : 'default';
        $data = isset($params['data']) ? (array) $params['data'] : [];
        $status = isset($params['status']) ? sanitize_text_field($params['status']) : 'active';
        $progress = isset($params['progress']) ? (float) $params['progress'] : 0.0;

        if (empty($toolType)) {
            return new WP_REST_Response(['error' => 'Missing required parameter: tool_type.'], 400);
        }

        $targetStudentId = isset($params['student_id']) ? (int) $params['student_id'] : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $stateId = $this->repository->saveState($targetStudentId, $toolType, $toolKey, $data, $status, $progress);
            
            // Invalidate aggregates transient cache if needed
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$targetStudentId}");

            // Fire Journey pipeline hook — consumed by JourneyEventHooks (decoupled, non-blocking)
            do_action('cnm_tool_state_saved', $targetStudentId, $toolType, $data);

            return new WP_REST_Response([
                'success'      => true,
                'state_id'     => $stateId,
                'last_updated' => current_time('mysql'),
                'message'      => 'State and history snapshot saved successfully.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * DELETE REST API: Soft delete the active current state.
     * Supports: Delete, Soft Delete only (recoverable by admin).
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function softDeleteState(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $toolType = $request->get_param('tool_type');
        $toolKey = $request->get_param('tool_key') ?: 'default';

        if (empty($toolType)) {
            return new WP_REST_Response(['error' => 'Missing required parameter: tool_type.'], 400);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $targetStudentId = isset($params['student_id']) ? (int) $params['student_id'] : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $success = $this->repository->softDeleteState($targetStudentId, $toolType, $toolKey);
            if (!$success) {
                return new WP_REST_Response(['error' => 'Failed to delete state, or state does not exist.'], 404);
            }

            return new WP_REST_Response([
                'success' => true,
                'message' => 'State soft-deleted successfully and archived in history.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST REST API: Recover soft-deleted state.
     * Supports: Recoverable by Admin.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function recoverState(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$currentUserId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        // Only administrator roles are authorized to recover deleted student states
        if (!$this->auth->hasRole('administrator')) {
            return new WP_REST_Response(['error' => 'Only administrators can recover deleted student entries.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $targetStudentId = isset($params['student_id']) ? (int) $params['student_id'] : 0;
        $toolType = isset($params['tool_type']) ? sanitize_text_field($params['tool_type']) : '';
        $toolKey = isset($params['tool_key']) ? sanitize_text_field($params['tool_key']) : 'default';

        if (!$targetStudentId || empty($toolType)) {
            return new WP_REST_Response(['error' => 'Missing required parameters: student_id and tool_type.'], 400);
        }

        try {
            $success = $this->repository->recoverState($targetStudentId, $toolType, $toolKey);
            if (!$success) {
                return new WP_REST_Response(['error' => 'Failed to recover state, or state not deleted.'], 404);
            }

            return new WP_REST_Response([
                'success' => true,
                'message' => 'State recovered successfully.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * GET REST API: Retrieve complete historical snapshot logs.
     * Supports: History, Data Retention.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getToolHistory(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $toolType = sanitize_text_field($request->get_param('tool_type'));
        $toolKey = sanitize_text_field($request->get_param('tool_key'));
        $limit = $request->get_param('limit') ? (int) $request->get_param('limit') : 100;

        if (empty($toolType)) {
            return new WP_REST_Response(['error' => 'Missing required parameter: tool_type.'], 400);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $history = $this->repository->getToolHistory($targetStudentId, $toolType, $toolKey ?: null, $limit);
            
            $data = [];
            foreach ($history as $row) {
                $data[] = [
                    'id'         => (int) $row->id,
                    'state_id'   => (int) $row->state_id,
                    'student_id' => (int) $row->student_id,
                    'tool_type'  => $row->tool_type,
                    'tool_key'   => $row->tool_key,
                    'status'     => $row->status,
                    'progress'   => (float) $row->progress,
                    'data'       => $row->data_decoded,
                    'created_at' => $row->created_at
                ];
            }

            return new WP_REST_Response($data, 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }
}
