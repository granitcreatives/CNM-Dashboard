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
        if ($currentUserId === 0) {
            return false;
        }
        if ($currentUserId === $targetUserId) {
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
        error_log('BUG_TRACKER_REST_HIT ' . json_encode($request->get_json_params()));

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

        $targetStudentId = isset($params['student_id']) && (int)$params['student_id'] > 0 ? (int) $params['student_id'] : 0;
        if (!$targetStudentId && isset($_COOKIE['cnm_admin_switched_student_id']) && (int)$_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $targetStudentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }
        if (!$targetStudentId) {
            $targetStudentId = $studentId;
        }

        if (!$this->checkAccess($studentId, $targetStudentId, $toolType)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);

            if ($status === 'completed') {
                $xpAmount = 0;
                $sourceId = $toolType . '_' . microtime(true) . '_' . mt_rand(1000, 99999);
                switch (strtolower($toolType)) {
                    case 'focus_session':
                    case 'refocus':
                        $xpAmount = 100;
                        break;
                    case 'brain_dump':
                    case 'rise_brain_dump':
                        $xpAmount = 20;
                        break;
                    case 'rewire':
                    case 'rewire_mission_launch':
                        $xpAmount = 75;
                        break;
                    case 'fear_deconstructor':
                        $xpAmount = 50;
                        break;
                    case 'power_zone':
                        $xpAmount = 15;
                        break;
                    case 'study_planner':
                        $xpAmount = 50;
                        break;
                    case 'bug_tracker':
                        $xpAmount = 10;
                        break;
                    case 'reset_engine':
                    case 'rewire_reset':
                        $xpAmount = 25;
                        break;
                }

                $result = $runtime->complete($targetStudentId, $toolType, $toolKey, $data, $xpAmount, $sourceId);
            } else {
                $result = $runtime->autosave($targetStudentId, $toolType, $toolKey, $data, $progress, null, $status);
            }

            // Append Recommendation Engine next best action & route to REST response
            if (is_array($result)) {
                $nextAction = \CNM\Dashboard\Services\RecommendationEngineService::getNextBestAction($targetStudentId);
                $result['next_action'] = $nextAction;
                $result['next_route']  = \CNM\Dashboard\Services\RecommendationEngineService::getNextBestRoute($nextAction);
            }

            // For Focus Block completions: append server-side FocusScorePolicy result
            if ($status === 'completed' && strtolower($toolType) === 'focus_block' && is_array($result)) {
                $scorePolicy = cnm_app(\CNM\Dashboard\Services\FocusScorePolicy::class);
                $xpPolicy    = cnm_app(\CNM\Dashboard\Services\FocusBlockXPPolicy::class);
                if ($scorePolicy && $xpPolicy) {
                    $scoreResult = $scorePolicy->evaluate($data, $xpPolicy);
                    $result['focus_score'] = $scoreResult['focus_score'];
                    $result['focus_rating'] = $scoreResult['rating'];
                }
                // Return the new Win Vault entry for client-side rendering (no write needed)
                $repo  = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
                $vault = $repo ? $repo->getCurrentState($targetStudentId, 'win_vault', 'default') : null;
                $result['win_vault_today'] = ($vault && isset($vault->data_decoded['wins']))
                    ? array_values(array_filter($vault->data_decoded['wins'], fn($w) => ($w['date'] ?? '') === date('Y-m-d')))
                    : [];
            }

            return new WP_REST_Response($result, 200);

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
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            $result = $runtime->cancel($targetStudentId, $toolType, $toolKey);
            
            if (!$result['success']) {
                return new WP_REST_Response(['error' => 'Failed to delete state, or state does not exist.'], 404);
            }

            return new WP_REST_Response($result, 200);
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
