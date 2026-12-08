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
     * Resolve the target student ID safely.
     *
     * @param WP_REST_Request $request
     * @param int             $currentUserId
     * @return int
     */
    protected function resolveTargetStudentId(WP_REST_Request $request, int $currentUserId): int {
        $target = $request->get_param('student_id') ? (int) $request->get_param('student_id') : 0;
        if (!$target) {
            $target = $request->get_param('target_student_id') ? (int) $request->get_param('target_student_id') : 0;
        }
        if (!$target) {
            $bodyParams = $this->extractRequestParams($request);
            if (isset($bodyParams['student_id']) && (int)$bodyParams['student_id'] > 0) {
                $target = (int)$bodyParams['student_id'];
            } elseif (isset($bodyParams['target_student_id']) && (int)$bodyParams['target_student_id'] > 0) {
                $target = (int)$bodyParams['target_student_id'];
            }
        }

        $isAdmin = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('administrator'));

        if (!$target && $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $target = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if (!$target) {
            $target = $currentUserId;
        }

        return $target;
    }

    /**
     * Check both ownership/delegation authority AND product entitlement.
     * Enforces that parents have strictly read-only access (writes return false).
     * Non-admins require the target student to have an active entitlement to toolType.
     *
     * @param int    $currentUserId The authenticated caller ID.
     * @param int    $targetUserId  The student ID whose data is being accessed.
     * @param string $toolType      The tool identifier (e.g. 'mock_autopsy', 'focus_block').
     * @param string $method        HTTP request method ('GET', 'POST', 'DELETE', etc.).
     * @return bool
     */
    protected function checkAccess(int $currentUserId, int $targetUserId, string $toolType = '', string $method = 'GET'): bool {
        if ($currentUserId <= 0 || $targetUserId <= 0) {
            return false;
        }

        // 1. Authorize Caller Relationship
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator');
        $isSelf  = ($currentUserId === $targetUserId);
        $isParent = false;

        if (!$isAdmin && !$isSelf) {
            // Check if caller is verified parent of target student
            if ($this->auth->isParentOf($currentUserId, $targetUserId)) {
                $isParent = true;
            } else {
                // Mismatched / foreign user without admin or parent rights
                return false;
            }
        }

        // 2. Enforce Parent Role Restriction: Strictly Read-Only & Allowlist Only
        if ($isParent) {
            $upperMethod = strtoupper($method);
            if (in_array($upperMethod, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
                // Parent writes to student records are strictly forbidden
                return false;
            }
            if (!\CNM\Dashboard\Services\Auth\AccessPolicy::isParentVisible($toolType)) {
                // Tool is private reflection or sensitive behavioural record
                return false;
            }
        }

        // 3. Administrator bypasses student entitlement checks for testing/management
        if ($isAdmin) {
            return true;
        }

        // 4. Enforce Authoritative Product Entitlement on Target Student
        // Non-admins (students and parents reading) require the student to have an active entitlement to the tool.
        if (empty($toolType)) {
            // Fail closed on empty/unknown tool type
            return false;
        }

        if (\CNM\Dashboard\Services\Auth\AccessPolicy::isSharedOrCore($toolType)) {
            return true;
        }

        return $this->auth->hasToolAccess($targetUserId, $toolType);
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

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType, 'GET')) {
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

            $decodedData = $state->data_decoded;
            $isParentCaller = ($studentId !== $targetStudentId) && (
                $this->auth->isParentOf($studentId, $targetStudentId) ||
                $this->auth->hasRole('parent') ||
                (wp_get_current_user() && in_array('parent', (array)wp_get_current_user()->roles, true))
            );
            if ($isParentCaller && $toolType === 'power_planner') {
                if (class_exists(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)) {
                    $decodedData = \CNM\Dashboard\App\Services\Refocus\PlanJourneyService::filterPlannerDataForParent($decodedData);
                }
            }

            return new WP_REST_Response([
                'found'        => true,
                'id'           => (int) $state->id,
                'student_id'   => (int) $state->student_id,
                'tool_type'    => $state->tool_type,
                'tool_key'     => $state->tool_key,
                'status'       => $state->status,
                'progress'     => (float) $state->progress,
                'revision'     => (int) ($state->data_decoded['revision'] ?? 0),
                'data'         => $decodedData,
                'created_at'   => $state->created_at,
                'last_updated' => $state->updated_at
            ], 200);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__);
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
    /**
     * Resolve stable logical-action identity for a tool completion.
     * Prioritizes explicit client headers/parameters/payload keys,
     * and falls back to deterministic payload hash for identical retries.
     *
     * @param WP_REST_Request $request
     * @param array           $params
     * @param array           $data
     * @param int             $studentId
     * @param string          $toolType
     * @param string          $toolKey
     * @return string
     */
    protected function resolveActionIdentity(WP_REST_Request $request, array $params, array $data, int $studentId, string $toolType, string $toolKey): string {
        // 1. Explicit Client Headers
        $headerKey = $request->get_header('idempotency-key') ?: $request->get_header('x-action-id');
        if (!empty($headerKey)) {
            return sanitize_text_field($headerKey);
        }

        // 2. Explicit Request Parameters / Options
        foreach (['action_id', 'idempotency_key', 'completion_id'] as $k) {
            if (!empty($params[$k])) {
                return sanitize_text_field((string) $params[$k]);
            }
            if (!empty($data[$k])) {
                return sanitize_text_field((string) $data[$k]);
            }
        }

        // 3. Domain-Specific Session / Task / Attempt Keys in $data
        if (!empty($data['session_id'])) {
            return "{$toolType}_session_" . sanitize_text_field((string) $data['session_id']);
        }
        if (!empty($data['task_id'])) {
            return "{$toolType}_task_" . sanitize_text_field((string) $data['task_id']);
        }
        if (!empty($data['attempt_id'])) {
            return "{$toolType}_attempt_" . sanitize_text_field((string) $data['attempt_id']);
        }
        if (!empty($data['entry_uid'])) {
            return "{$toolType}_entry_" . sanitize_text_field((string) $data['entry_uid']);
        }
        if (!empty($data['submission_id'])) {
            return "{$toolType}_submission_" . sanitize_text_field((string) $data['submission_id']);
        }

        // 4. No implicit payload-hash fallback: require retry-stable client or domain identity
        return '';
    }

    /**
     * REST API: Issue a fresh retry-stable logical action identity for clients prior to mutation.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function issueActionIdentity(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }
        $params = $request->get_json_params() ?: $request->get_body_params();
        $toolType = isset($params['tool_type']) ? sanitize_text_field($params['tool_type']) : 'tool';
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        $actionId = 'act_' . sanitize_key($toolType) . '_' . $targetStudentId . '_' . wp_generate_uuid4();
        return new WP_REST_Response([
            'success'   => true,
            'action_id' => $actionId,
        ], 200);
    }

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

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        if (!$this->checkAccess($studentId, $targetStudentId, $toolType, 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $options = [];
        if (isset($params['expected_revision']) && $params['expected_revision'] !== null && $params['expected_revision'] !== '') {
            $options['expected_revision'] = (int) $params['expected_revision'];
        } elseif (isset($data['expected_revision']) && $data['expected_revision'] !== null && $data['expected_revision'] !== '') {
            $options['expected_revision'] = (int) $data['expected_revision'];
        }

        try {
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);

            if ($status === 'completed') {
                $sourceId = $this->resolveActionIdentity($request, $params, $data, $targetStudentId, $toolType, $toolKey);
                if (empty($sourceId)) {
                    return new WP_REST_Response([
                        'success' => false,
                        'error'   => "Missing required retry-stable action identity ('action_id', 'idempotency_key', or 'Idempotency-Key' header) for completion mutation.",
                        'code'    => 400
                    ], 400);
                }
                $xpAmount = 0;
                $options['action_id'] = $sourceId;
                $options['durable_outbox'] = true;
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

                $result = $runtime->complete($targetStudentId, $toolType, $toolKey, $data, $xpAmount, $sourceId, null, $options);
            } else {
                $result = $runtime->autosave($targetStudentId, $toolType, $toolKey, $data, $progress, null, $status, $options);
            }

            // Check for conflict or error response from runtime
            if (is_array($result) && !empty($result['conflict'])) {
                return new WP_REST_Response($result, 409);
            }
            if (is_array($result) && empty($result['success']) && !empty($result['code'])) {
                return new WP_REST_Response($result, (int) $result['code']);
            }

            // Append Recommendation Engine next best action & route to REST response
            if (is_array($result)) {
                $nextAction = \CNM\Dashboard\Services\RecommendationEngineService::getNextBestAction($targetStudentId);
                $result['next_action'] = $nextAction;
                $result['next_route']  = \CNM\Dashboard\Services\RecommendationEngineService::getNextBestRoute($nextAction);
                $aggregator = cnm_app(\CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService::class);
                if ($aggregator) {
                    $dashboardData = $aggregator->getDashboardData($targetStudentId);
                    $result['next_best_action'] = $dashboardData->next_best_action ?? null;
                }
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
            return cnm_server_error_response($e, __METHOD__);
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

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType, 'DELETE')) {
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
            return cnm_server_error_response($e, __METHOD__);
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
            return cnm_server_error_response($e, __METHOD__);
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

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, $toolType, 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $history = $this->repository->getToolHistory($targetStudentId, $toolType, $toolKey ?: null, $limit);
            
            $isParentCaller = ($studentId !== $targetStudentId) && (
                $this->auth->isParentOf($studentId, $targetStudentId) ||
                $this->auth->hasRole('parent') ||
                (wp_get_current_user() && in_array('parent', (array)wp_get_current_user()->roles, true))
            );

            $data = [];
            foreach ($history as $row) {
                $rowDecoded = $row->data_decoded;
                if ($isParentCaller && $toolType === 'power_planner') {
                    if (class_exists(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)) {
                        $rowDecoded = \CNM\Dashboard\App\Services\Refocus\PlanJourneyService::filterPlannerDataForParent($rowDecoded);
                    }
                }
                $data[] = [
                    'id'         => (int) $row->id,
                    'state_id'   => (int) $row->state_id,
                    'student_id' => (int) $row->student_id,
                    'tool_type'  => $row->tool_type,
                    'tool_key'   => $row->tool_key,
                    'status'     => $row->status,
                    'progress'   => (float) $row->progress,
                    'data'       => $rowDecoded,
                    'created_at' => $row->created_at
                ];
            }

            return new WP_REST_Response($data, 200);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * GET REST API: Retrieve authoritative next best action and recommendation for student.
     * Supports: Live mentor update, authenticated student-access boundary.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getRecommendation(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'dashboard', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $aggregator = cnm_app(\CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService::class);
            if ($aggregator) {
                $dashboardData = $aggregator->getDashboardData($targetStudentId, $studentId);
                return new WP_REST_Response([
                    'success' => true,
                    'next_best_action' => $dashboardData->next_best_action ?? null,
                ], 200);
            }
            return new WP_REST_Response(['error' => 'Recommendation service unavailable.'], 500);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * GET REST API: Retrieve authoritative Operator Profile read model.
     * Uses existing access checks and calls OperatorProfileReadModelService.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getOperatorProfile(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'operator_profile', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $readModelService = cnm_app(\CNM\Dashboard\Services\OperatorProfileReadModelService::class);
            if ($readModelService) {
                $profile = $readModelService->buildProfile($targetStudentId);
                return new WP_REST_Response([
                    'success' => true,
                    'profile' => $profile,
                ], 200);
            }
            return new WP_REST_Response(['error' => 'Operator profile service unavailable.'], 500);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Get Progress Radar read model for the current/selected student.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getProgressRadar(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'progress_radar', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $period = $request->get_param('period') ? sanitize_text_field($request->get_param('period')) : '7d';

        try {
            $readModelService = cnm_app(\CNM\Dashboard\Services\ProgressRadarReadModelService::class);
            if ($readModelService) {
                $radar = $readModelService->buildRadar($targetStudentId, $period);
                return new WP_REST_Response([
                    'success' => true,
                    'radar'   => $radar,
                ], 200);
            }
            return new WP_REST_Response(['error' => 'Progress radar service unavailable.'], 500);
        } catch (\Exception $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Apply disposable fixture-only transient failure injection on Blueprint endpoints when armed for verification.
     */
    protected function applyBlueprintFixtureTransientFailureIfArmed(
        int $studentId,
        \CNM\Dashboard\Services\BlueprintReadModelService $service,
        string $operation = 'read'
    ): bool {
        if ($studentId <= 0 || empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            return false;
        }
        $transientKey = 'cnm_test_bp_fail_' . $studentId;
        $cfg = get_transient($transientKey);
        if (!is_array($cfg) || (int) ($cfg['remaining'] ?? 0) <= 0) {
            return false;
        }
        if (!empty($cfg['operation']) && (string) $cfg['operation'] !== 'any' && (string) $cfg['operation'] !== $operation) {
            return false;
        }

        $remaining = (int) $cfg['remaining'] - 1;
        if ($remaining <= 0) {
            delete_transient($transientKey);
        } else {
            $cfg['remaining'] = $remaining;
            set_transient($transientKey, $cfg, 120);
        }

        $defaultSource = ($operation === 'read') ? 'blueprint_state' : 'blueprint_write';
        $source = !empty($cfg['source']) ? (string) $cfg['source'] : $defaultSource;
        $message = !empty($cfg['message']) ? (string) $cfg['message'] : 'Simulated temporary Blueprint storage failure.';
        $service->setSimulatedFailure($source, $message);
        return true;
    }

    /**
     * GET REST API: Retrieve authoritative 90-Day Blueprint read model.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getBlueprintState(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'blueprint', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $isParentCaller = ($studentId !== $targetStudentId) && (
            $this->auth->isParentOf($studentId, $targetStudentId) ||
            $this->auth->hasRole('parent') ||
            (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
        );

        $service = cnm_app(\CNM\Dashboard\Services\BlueprintReadModelService::class);
        if (!$service) {
            return new WP_REST_Response(['error' => 'Blueprint service unavailable.'], 500);
        }

        $armed = $this->applyBlueprintFixtureTransientFailureIfArmed($targetStudentId, $service, 'read');
        try {
            $blueprint = $service->buildBlueprint($targetStudentId, [
                'is_parent_viewer'     => $isParentCaller,
                'throw_on_state_error' => true,
            ]);
            return new WP_REST_Response([
                'success'   => true,
                'blueprint' => $blueprint,
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response([
                'success'   => false,
                'retryable' => true,
                'error'     => 'We could not load your 90-Day Blueprint right now: ' . $e->getMessage(),
            ], 503);
        } finally {
            if ($armed) {
                $service->clearSimulatedFailures();
            }
        }
    }

    /**
     * POST REST API: Recalculate or preview draft Blueprint with modified assumptions.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function generateBlueprintDraft(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request) ?: $request->get_params();
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'blueprint', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        // Server-side validation
        if (!empty($params['start_date'])) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $params['start_date'])) {
                return new WP_REST_Response(['error' => 'Invalid start_date format (YYYY-MM-DD required).'], 400);
            }
        }
        if (!empty($params['exam_date'])) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $params['exam_date'])) {
                return new WP_REST_Response(['error' => 'Invalid exam_date format (YYYY-MM-DD required).'], 400);
            }
        }
        if (!empty($params['start_date']) && !empty($params['exam_date'])) {
            if ($params['exam_date'] <= $params['start_date']) {
                return new WP_REST_Response(['error' => 'Exam date must be after plan start date.'], 400);
            }
        }
        if (isset($params['buffer_pct'])) {
            if (!is_numeric($params['buffer_pct']) || $params['buffer_pct'] < 0 || $params['buffer_pct'] > 50) {
                return new WP_REST_Response(['error' => 'Buffer percentage must be between 0% and 50%.'], 400);
            }
        }

        $service = cnm_app(\CNM\Dashboard\Services\BlueprintReadModelService::class);
        if (!$service) {
            return new WP_REST_Response(['error' => 'Blueprint service unavailable.'], 500);
        }

        $op = !empty($params['preview_only']) ? 'preview' : 'write';
        $armed = $this->applyBlueprintFixtureTransientFailureIfArmed($targetStudentId, $service, $op);
        try {
            $result = $service->recalculate($targetStudentId, $params);
            if (empty($result['success'])) {
                $code = (int) ($result['code'] ?? (!empty($result['conflict']) ? 409 : 400));
                return new WP_REST_Response($result, $code);
            }
            return new WP_REST_Response($result, 200);
        } catch (\RuntimeException $e) {
            return new WP_REST_Response(['success' => false, 'retryable' => true, 'error' => $e->getMessage()], 503);
        } catch (\Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } finally {
            if ($armed) {
                $service->clearSimulatedFailures();
            }
        }
    }

    /**
     * POST REST API: Save approved Blueprint state, assumptions, editable phase priorities & milestones.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveBlueprint(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request) ?: $request->get_params();
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'blueprint', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        // Validate any saved task durations or dates
        $stateData = $params['data'] ?? $params;
        if (isset($stateData['proposed_tasks_next_7_days']) && is_array($stateData['proposed_tasks_next_7_days'])) {
            foreach ($stateData['proposed_tasks_next_7_days'] as $task) {
                if (!empty($task['planned_date']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $task['planned_date'])) {
                    return new WP_REST_Response(['error' => 'Invalid task planned_date format.'], 400);
                }
                if (isset($task['estimated_minutes'])) {
                    $dur = (int) $task['estimated_minutes'];
                    if ($dur < 15 || $dur > 360) {
                        return new WP_REST_Response(['error' => 'Task duration must be between 15 and 360 minutes.'], 400);
                    }
                }
            }
        }

        $service = cnm_app(\CNM\Dashboard\Services\BlueprintReadModelService::class);
        if (!$service) {
            return new WP_REST_Response(['error' => 'Blueprint service unavailable.'], 500);
        }

        $isStructuredV1Save = !isset($params['data']) && (
            array_key_exists('expected_version', $params)
            || isset($params['assumptions'])
            || isset($params['phase_plans'])
            || isset($params['goal_statement'])
        );

        $armed = $this->applyBlueprintFixtureTransientFailureIfArmed($targetStudentId, $service, 'write');
        try {
            if ($isStructuredV1Save) {
                $expectedVersion = (array_key_exists('expected_version', $params)
                    && $params['expected_version'] !== null
                    && $params['expected_version'] !== '')
                    ? (int) $params['expected_version']
                    : null;
                $res = $service->saveBlueprintValidated($targetStudentId, $params, $expectedVersion);
                if (empty($res['success'])) {
                    $code = (int) ($res['code'] ?? (!empty($res['conflict']) ? 409 : 503));
                    return new WP_REST_Response($res, $code);
                }
                return new WP_REST_Response($res, 200);
            }

            $savedOk = $service->saveRawBlueprintState($targetStudentId, $stateData);
            if (!$savedOk) {
                return new WP_REST_Response([
                    'success'   => false,
                    'retryable' => true,
                    'error'     => 'Blueprint draft could not be saved right now due to a database error. Please retry.',
                ], 503);
            }
            $updatedBp = $service->buildBlueprint($targetStudentId);
            return new WP_REST_Response([
                'success'   => true,
                'message'   => 'Blueprint saved successfully.',
                'blueprint' => $updatedBp,
            ], 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['success' => false, 'retryable' => true, 'error' => $e->getMessage()], 503);
        } finally {
            if ($armed) {
                $service->clearSimulatedFailures();
            }
        }
    }

    /**
     * POST REST API: Explicitly apply selected Blueprint tasks to Weekly Planner (`power_planner`) and Daily Missions.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function publishBlueprintToPlanner(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request) ?: $request->get_params();
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'blueprint', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $customTasks = isset($params['tasks']) && is_array($params['tasks']) ? $params['tasks'] : null;
        if ($customTasks !== null) {
            foreach ($customTasks as $t) {
                if (empty($t['planned_date']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $t['planned_date'])) {
                    return new WP_REST_Response(['error' => 'Invalid or missing task planned_date.'], 400);
                }
                $dur = isset($t['estimated_minutes']) ? (int) $t['estimated_minutes'] : 60;
                if ($dur < 15 || $dur > 360) {
                    return new WP_REST_Response(['error' => 'Task estimated duration must be between 15 and 360 minutes.'], 400);
                }
            }
        }

        $service = cnm_app(\CNM\Dashboard\Services\BlueprintReadModelService::class);
        if (!$service) {
            return new WP_REST_Response(['error' => 'Blueprint service unavailable.'], 500);
        }

        $armed = $this->applyBlueprintFixtureTransientFailureIfArmed($targetStudentId, $service, 'publish');
        try {
            $options = [];
            if (isset($params['base_revision'])) {
                $options['base_revision'] = (int) $params['base_revision'];
            }
            if (array_key_exists('selected_task_ids', $params) && is_array($params['selected_task_ids'])) {
                $options['selected_task_ids'] = $params['selected_task_ids'];
            }
            $publishResult = $service->publishToPlanner($targetStudentId, $customTasks, $options);
            if (!$publishResult['success']) {
                $statusCode = isset($publishResult['code'])
                    ? (int) $publishResult['code']
                    : ((!empty($publishResult['conflict']) || !empty($publishResult['busy']))
                        ? 409
                        : (str_contains(strtolower((string) ($publishResult['error'] ?? '')), 'database error') ? 503 : 400));
                return new WP_REST_Response($publishResult, $statusCode);
            }
            $updatedBp = $service->buildBlueprint($targetStudentId);
            $publishResult['blueprint'] = $updatedBp;
            return new WP_REST_Response($publishResult, 200);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['success' => false, 'retryable' => true, 'error' => $e->getMessage()], 503);
        } finally {
            if ($armed) {
                $service->clearSimulatedFailures();
            }
        }
    }

    /**
     * GET REST API: Retrieve Review Queue items partitioned into Overdue, Due Today, and Upcoming.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getReviewQueueItems(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'review_queue', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
            $includeArchived = (bool) $request->get_param('include_archived');
            $data = $repo->getItemsForStudent($targetStudentId, $includeArchived);
            return new WP_REST_Response(array_merge(['success' => true], $data), 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Helper to reliably extract request params from JSON body, form body, or raw body.
     */
    protected function extractRequestParams(WP_REST_Request $request): array {
        $params = $request->get_json_params();
        if (empty($params)) {
            $raw = $request->get_body();
            if (!empty($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $params = $decoded;
                }
            }
        }
        if (empty($params)) {
            $params = $request->get_body_params();
        }
        return is_array($params) ? $params : [];
    }

    /**
     * POST REST API: Create or update a Review Queue item.
     * Enforces optimistic concurrency on edit via expected_version.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveReviewQueueItem(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        // Strict Parent Protection: Parents are strictly read-only and forbidden from mutating review items
        $isParentCaller = (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
            || ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('parent'))
            || ($this->auth && method_exists($this->auth, 'isParentOf') && $this->auth->isParentOf($studentId, $targetStudentId));
        if ($isParentCaller) {
            return new WP_REST_Response([
                'error'      => 'Parents are strictly forbidden from mutating review queue items.',
                'error_code' => 'parent_write_forbidden'
            ], 403);
        }

        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isSelfOrAdmin = ($studentId === $targetStudentId || $isAdmin);
        if (!$isSelfOrAdmin) {
            return new WP_REST_Response([
                'error'      => 'Forbidden: You cannot modify another student\'s review queue.',
                'error_code' => 'forbidden'
            ], 403);
        }

        // Entitlement Check: Permit either REFOCUS or RECONNECT (for formula recall items from courses/library)
        $hasAccess = $this->checkAccess($studentId, $targetStudentId, 'review_queue', 'POST');
        if (!$hasAccess && $isSelfOrAdmin) {
            $isFormulaRecall = !empty($params['source_key'])
                || (!empty($params['subject']) && stripos((string)$params['subject'], 'Formula') !== false)
                || (!empty($params['item_type']) && $params['item_type'] === 'formula');

            if ($isFormulaRecall && $this->auth && method_exists($this->auth, 'hasStudentProductAccess')) {
                if ($this->auth->hasStudentProductAccess($targetStudentId, 'reconnect') || $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')) {
                    $hasAccess = true;
                }
            }
        }

        if (!$hasAccess) {
            return new WP_REST_Response([
                'error'      => 'Permission denied: active REFOCUS or RECONNECT entitlement required.',
                'error_code' => 'entitlement_required'
            ], 403);
        }

        $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
        $itemUid = !empty($params['item_uid']) ? sanitize_text_field($params['item_uid']) : null;

        try {
            if ($itemUid) {
                // Update
                if (!isset($params['expected_version'])) {
                    return new WP_REST_Response([
                        'error'   => 'Missing required expected_version for item edit.',
                        'message' => 'Missing required expected_version for item edit.'
                    ], 400);
                }
                $expectedVersion = (int) $params['expected_version'];
                $result = $repo->updateItem($itemUid, $targetStudentId, $params, $expectedVersion);
                if (!empty($result['conflict'])) {
                    return new WP_REST_Response($result, 409);
                }
                return new WP_REST_Response($result, 200);
            } else {
                // Create
                $item = $repo->createItem($targetStudentId, $params);
                return new WP_REST_Response(['success' => true, 'item' => $item], 200);
            }
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Archive or unarchive a Review Queue item.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function archiveReviewQueueItem(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        // Strict Parent Protection: Parents are strictly read-only and forbidden from mutating review items
        $isParentCaller = (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
            || ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('parent'))
            || ($this->auth && method_exists($this->auth, 'isParentOf') && $this->auth->isParentOf($studentId, $targetStudentId));
        if ($isParentCaller) {
            return new WP_REST_Response([
                'error'      => 'Parents are strictly forbidden from mutating review queue items.',
                'error_code' => 'parent_write_forbidden'
            ], 403);
        }

        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isSelfOrAdmin = ($studentId === $targetStudentId || $isAdmin);
        if (!$isSelfOrAdmin) {
            return new WP_REST_Response([
                'error'      => 'Forbidden: You cannot modify another student\'s review queue.',
                'error_code' => 'forbidden'
            ], 403);
        }

        // Entitlement Check: Permit either REFOCUS or RECONNECT (for formula recall items from courses/library)
        $hasAccess = $this->checkAccess($studentId, $targetStudentId, 'review_queue', 'POST');
        if (!$hasAccess && $isSelfOrAdmin) {
            $isFormulaRecall = !empty($params['source_key'])
                || (!empty($params['subject']) && stripos((string)$params['subject'], 'Formula') !== false)
                || (!empty($params['item_type']) && $params['item_type'] === 'formula');

            if ($isFormulaRecall && $this->auth && method_exists($this->auth, 'hasStudentProductAccess')) {
                if ($this->auth->hasStudentProductAccess($targetStudentId, 'reconnect') || $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')) {
                    $hasAccess = true;
                }
            }
        }

        if (!$hasAccess) {
            return new WP_REST_Response([
                'error'      => 'Permission denied: active REFOCUS or RECONNECT entitlement required.',
                'error_code' => 'entitlement_required'
            ], 403);
        }

        $itemUid = !empty($params['item_uid']) ? sanitize_text_field($params['item_uid']) : null;
        if (!$itemUid) {
            return new WP_REST_Response(['error' => 'Missing item_uid.'], 400);
        }
        $isArchived = !empty($params['is_archived']);

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
            $success = $repo->archiveItem($itemUid, $targetStudentId, $isArchived);
            return new WP_REST_Response(['success' => $success, 'is_archived' => $isArchived], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Record active recall review result with idempotency check.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function recordReviewRecall(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        // Strict Parent Protection: Parents are strictly read-only and forbidden from mutating review items
        $isParentCaller = (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
            || ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('parent'))
            || ($this->auth && method_exists($this->auth, 'isParentOf') && $this->auth->isParentOf($studentId, $targetStudentId));
        if ($isParentCaller) {
            return new WP_REST_Response([
                'error'      => 'Parents are strictly forbidden from mutating review queue items.',
                'error_code' => 'parent_write_forbidden'
            ], 403);
        }

        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isSelfOrAdmin = ($studentId === $targetStudentId || $isAdmin);
        if (!$isSelfOrAdmin) {
            return new WP_REST_Response([
                'error'      => 'Forbidden: You cannot modify another student\'s review queue.',
                'error_code' => 'forbidden'
            ], 403);
        }

        // Entitlement Check: Permit either REFOCUS or RECONNECT (for formula recall items from courses/library)
        $hasAccess = $this->checkAccess($studentId, $targetStudentId, 'review_queue', 'POST');
        if (!$hasAccess && $isSelfOrAdmin) {
            $isFormulaRecall = !empty($params['source_key'])
                || (!empty($params['subject']) && stripos((string)$params['subject'], 'Formula') !== false)
                || (!empty($params['item_type']) && $params['item_type'] === 'formula');

            if ($isFormulaRecall && $this->auth && method_exists($this->auth, 'hasStudentProductAccess')) {
                if ($this->auth->hasStudentProductAccess($targetStudentId, 'reconnect') || $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')) {
                    $hasAccess = true;
                }
            }
        }

        if (!$hasAccess) {
            return new WP_REST_Response([
                'error'      => 'Permission denied: active REFOCUS or RECONNECT entitlement required.',
                'error_code' => 'entitlement_required'
            ], 403);
        }

        $submissionId = !empty($params['submission_id']) ? substr(sanitize_text_field($params['submission_id']), 0, 64) : null;
        $itemUid = !empty($params['item_uid']) ? sanitize_text_field($params['item_uid']) : null;
        $recallResult = !empty($params['recall_result']) ? sanitize_text_field($params['recall_result']) : null;
        $customNextDate = !empty($params['custom_next_date']) ? sanitize_text_field($params['custom_next_date']) : null;

        if (!$submissionId || !$itemUid || !$recallResult) {
            return new WP_REST_Response(['error' => 'Missing submission_id, item_uid, or recall_result.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
            $result = $repo->recordReview($submissionId, $itemUid, $targetStudentId, $recallResult, $customNextDate);
            $statusCode = !empty($result['code']) ? (int) $result['code'] : 200;
            return new WP_REST_Response($result, $statusCode);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $status = in_array((int) $e->getCode(), [400, 403, 404, 409], true) ? (int) $e->getCode() : 500;
            if ($status >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $status);
        }
    }

    /**
     * POST REST API: Schedule an optional Revision Task into Power Planner.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function scheduleReviewPlannerTask(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);

        // Strict Parent Protection: Parents are strictly read-only and forbidden from mutating review items
        $isParentCaller = (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
            || ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('parent'))
            || ($this->auth && method_exists($this->auth, 'isParentOf') && $this->auth->isParentOf($studentId, $targetStudentId));
        if ($isParentCaller) {
            return new WP_REST_Response([
                'error'      => 'Parents are strictly forbidden from mutating review queue items.',
                'error_code' => 'parent_write_forbidden'
            ], 403);
        }

        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isSelfOrAdmin = ($studentId === $targetStudentId || $isAdmin);
        if (!$isSelfOrAdmin) {
            return new WP_REST_Response([
                'error'      => 'Forbidden: You cannot modify another student\'s review queue.',
                'error_code' => 'forbidden'
            ], 403);
        }

        // Entitlement Check: Scheduling planner tasks strictly requires REFOCUS entitlement (never reconnect-only)
        $hasAccess = $this->checkAccess($studentId, $targetStudentId, 'review_queue', 'POST')
            && ($this->auth && method_exists($this->auth, 'hasStudentProductAccess') ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus') : true);

        if (!$hasAccess) {
            return new WP_REST_Response([
                'error'      => 'Permission denied: active REFOCUS entitlement required to schedule planner tasks.',
                'error_code' => 'entitlement_required'
            ], 403);
        }

        $itemUid = !empty($params['item_uid']) ? sanitize_text_field($params['item_uid']) : null;
        $date = !empty($params['date']) ? sanitize_text_field($params['date']) : null;
        $slot = !empty($params['slot']) ? sanitize_text_field($params['slot']) : 'Morning';
        $duration = !empty($params['duration']) ? (int) $params['duration'] : 60;
        $notes = isset($params['notes']) ? sanitize_textarea_field($params['notes']) : null;
        $clientTaskId = !empty($params['client_task_id']) ? sanitize_text_field($params['client_task_id']) : null;

        if (!$itemUid || !$date) {
            return new WP_REST_Response(['error' => 'Missing item_uid or date.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
            $result = $repo->schedulePlannerTask($itemUid, $targetStudentId, $date, $slot, $duration, $notes, $clientTaskId);
            $statusCode = !empty($result['success']) ? 200 : (!empty($result['code']) ? $result['code'] : 400);
            return new WP_REST_Response($result, $statusCode);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * GET REST API: Get all test score attempts for student (Mock Autopsy selector).
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getMockAutopsyTests(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $tests = $repo->getStudentTests($targetStudentId);
            return new WP_REST_Response(['success' => true, 'tests' => $tests], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * GET REST API: Get full autopsy detail, metrics, marks breakdown, reconciliation & observations.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getMockAutopsyDetail(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $scoreId = (int) $request->get_param('score_id');
        if (!$scoreId) {
            return new WP_REST_Response(['error' => 'Missing score_id parameter.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $detail = method_exists($repo, 'getAutopsyDetailReadOnly')
                ? $repo->getAutopsyDetailReadOnly($scoreId, $targetStudentId)
                : $repo->getAutopsyDetail($scoreId, $targetStudentId, true);

            // Redact private notes and question reflections for parent viewers
            $isParentCaller = ($studentId !== $targetStudentId) && (
                ($this->auth && method_exists($this->auth, 'isParentOf') && $this->auth->isParentOf($studentId, $targetStudentId)) ||
                ($this->auth && method_exists($this->auth, 'hasRole') && $this->auth->hasRole('parent')) ||
                (wp_get_current_user() && in_array('parent', (array) wp_get_current_user()->roles, true))
            );

            if ($isParentCaller) {
                if (isset($detail['autopsy']['notes'])) {
                    $detail['autopsy']['notes'] = '';
                }
                if (!empty($detail['items']) && is_array($detail['items'])) {
                    foreach ($detail['items'] as &$item) {
                        $item['what_happened'] = '';
                        $item['corrective_action'] = '';
                        $item['unattempted_reason'] = '';
                    }
                    unset($item);
                }
            }

            return new WP_REST_Response(array_merge(['success' => true], $detail), 200);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Save or update a question review mistake entry.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveMockAutopsyEntry(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $scoreId = (int) ($params['score_id'] ?? 0);
        if (!$scoreId) {
            return new WP_REST_Response(['error' => 'Missing score_id parameter.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $savedEntry = $repo->saveMistakeEntry($targetStudentId, $params);
            $detail = $repo->getAutopsyDetail($scoreId, $targetStudentId);

            return new WP_REST_Response([
                'success'        => true,
                'message'        => 'Question entry saved successfully.',
                'entry'          => $savedEntry,
                'metrics'        => $detail['metrics'],
                'marks'          => $detail['marks'],
                'reconciliation' => $detail['reconciliation'],
                'observations'   => $detail['observations'],
                'suggested'      => $detail['suggested']
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * DELETE REST API: Delete a question review mistake entry.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function deleteMockAutopsyEntry(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'DELETE')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $entryUid = !empty($params['entry_uid']) ? sanitize_text_field($params['entry_uid']) : null;
        if (!$entryUid) {
            return new WP_REST_Response(['error' => 'Missing entry_uid parameter.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $deleted = $repo->deleteMistakeEntry($entryUid, $targetStudentId);
            return new WP_REST_Response(['success' => $deleted, 'entry_uid' => $entryUid], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Update overall autopsy status ('in_progress', 'completed', 'archived').
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function updateMockAutopsyStatus(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $scoreId = (int) ($params['score_id'] ?? 0);
        $status = sanitize_text_field($params['status'] ?? 'in_progress');
        $notes = isset($params['notes']) ? sanitize_textarea_field($params['notes']) : null;

        if (!$scoreId) {
            return new WP_REST_Response(['error' => 'Missing score_id.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $autopsy = $repo->updateAutopsyStatus($scoreId, $targetStudentId, $status, $notes);
            return new WP_REST_Response(['success' => true, 'autopsy' => $autopsy], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Record follow-up practice attempt.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveMockAutopsyFollowup(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $followup = $repo->saveFollowup($targetStudentId, $params);
            return new WP_REST_Response(['success' => true, 'followup' => $followup], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Schedule a corrective task into Weekly Power Planner.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function scheduleMockAutopsyPlannerTask(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $entryUid = !empty($params['entry_uid']) ? sanitize_text_field($params['entry_uid']) : null;
        $date = !empty($params['date']) ? sanitize_text_field($params['date']) : null;
        $slot = !empty($params['slot']) ? sanitize_text_field($params['slot']) : 'Morning';
        $duration = !empty($params['duration']) ? (int) $params['duration'] : 45;
        $objective = isset($params['objective']) ? sanitize_textarea_field($params['objective']) : null;
        $clientTaskId = !empty($params['client_task_id']) ? sanitize_text_field($params['client_task_id']) : null;

        if (!$entryUid || !$date) {
            return new WP_REST_Response(['error' => 'Missing entry_uid or date parameter.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $result = $repo->schedulePlannerTask($entryUid, $targetStudentId, $date, $slot, $duration, $objective, $clientTaskId);
            $statusCode = !empty($result['success']) ? 200 : (!empty($result['code']) ? $result['code'] : 400);
            return new WP_REST_Response($result, $statusCode);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            $code = $e->getCode() === 403 ? 403 : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: 1-Click Add to Review Queue.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function addMockAutopsyToReviewQueue(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'mock_autopsy', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $entryUid = !empty($params['entry_uid']) ? sanitize_text_field($params['entry_uid']) : null;
        $customPrompt = !empty($params['custom_prompt']) ? sanitize_textarea_field($params['custom_prompt']) : null;
        $customNote = !empty($params['custom_note']) ? sanitize_textarea_field($params['custom_note']) : null;

        if (!$entryUid) {
            return new WP_REST_Response(['error' => 'Missing entry_uid parameter.'], 400);
        }

        try {
            $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
            $options = [];
            // Server-side bound on client-controlled lock timeout (1 to 3 seconds, default 2s)
            $clientTimeout = isset($params['lock_timeout']) ? (int) $params['lock_timeout'] : 2;
            $options['lock_timeout'] = min(max($clientTimeout, 1), 3);
            $result = $repo->addToReviewQueue($entryUid, $targetStudentId, $customPrompt, $customNote, $options);
            $statusCode = !empty($result['code']) ? (int) $result['code'] : 200;
            return new WP_REST_Response($result, $statusCode);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $code = in_array((int) $e->getCode(), [400, 403, 404, 409], true) ? (int) $e->getCode() : 500;
            if ($code >= 500) {
                return cnm_server_error_response($e, __METHOD__);
            }
            return new WP_REST_Response(['error' => $e->getMessage()], $code);
        }
    }

    /**
     * POST REST API: Toggle completion status of a task on the Today view.
     * Supports tasks from Power Planner, Daily Missions, or Review Queue.
     */
    public function toggleTodayTask(\WP_REST_Request $request): \WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'dashboard', 'POST')) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $taskId = !empty($params['task_id']) ? sanitize_text_field((string)$params['task_id']) : null;
        $source = !empty($params['source']) ? sanitize_text_field((string)$params['source']) : 'planner';
        $done = !empty($params['done']);

        if (!$taskId) {
            return new \WP_REST_Response(['error' => 'Missing task_id parameter.'], 400);
        }

        global $wpdb;
        $todayStr = wp_date('Y-m-d');

        try {
            if ($source === 'review_queue') {
                if (!$this->checkAccess($studentId, $targetStudentId, 'review_queue', 'POST')) {
                    return new \WP_REST_Response(['error' => 'Permission denied: REFOCUS entitlement required for review queue.'], 403);
                }
                $itemUid = !empty($params['item_uid']) ? sanitize_text_field((string)$params['item_uid']) : str_replace('due_rev_', '', $taskId);
                $defaultSubId = 'sub_' . substr(md5($itemUid . '_' . microtime(true)), 0, 32);
                $submissionId = !empty($params['submission_id']) ? substr(sanitize_text_field((string)$params['submission_id']), 0, 64) : $defaultSubId;
                $rqRepo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
                $result = $rqRepo->recordReview($submissionId, $itemUid, $targetStudentId, $done ? 'recalled_independently' : 'could_not_recall');
                return new \WP_REST_Response([
                    'success' => true,
                    'task_id' => $taskId,
                    'done'    => $done,
                    'message' => 'Review state updated successfully.'
                ], 200);
            } elseif ($source === 'mission') {
                $slot = isset($params['slot']) ? (int)$params['slot'] : (int)str_replace('mission_', '', $taskId);
                $wpdb->update(
                    $wpdb->prefix . 'cnm_daily_missions',
                    [
                        'is_completed'   => $done ? 1 : 0,
                        'mission_status' => $done ? 'Completed' : 'Pending'
                    ],
                    [
                        'student_id'    => $targetStudentId,
                        'mission_slot'  => $slot,
                        'assigned_date' => $todayStr
                    ],
                    ['%d', '%s'],
                    ['%d', '%d', '%s']
                );
                return new \WP_REST_Response([
                    'success' => true,
                    'task_id' => $taskId,
                    'done'    => $done,
                    'message' => 'Mission state updated successfully.'
                ], 200);
            } else {
                $toolRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
                $state = $toolRepo->getState($targetStudentId, 'power_planner', 'default');
                if (!$state || empty($state['data']['planner'][$todayStr]['blocks'])) {
                    return new \WP_REST_Response(['error' => 'No active planner blocks found for today.'], 404);
                }

                $data = $state['data'];
                $found = false;
                foreach ($data['planner'][$todayStr]['blocks'] as &$blk) {
                    if (($blk['id'] ?? '') === $taskId) {
                        $blk['status'] = $done ? 'Completed' : 'Not Started';
                        $blk['is_completed'] = $done;
                        $found = true;
                        break;
                    }
                }
                unset($blk);

                if (!$found) {
                    return new \WP_REST_Response(['error' => 'Task not found in today\'s planner.'], 404);
                }

                $currentRev = (int)($data['revision'] ?? 0);
                $data['revision'] = $currentRev + 1;
                $toolRepo->saveState($targetStudentId, 'power_planner', 'default', $data, 'active', 0.0, ['expected_revision' => $currentRev]);
                return new \WP_REST_Response([
                    'success' => true,
                    'task_id' => $taskId,
                    'done'    => $done,
                    'message' => 'Planner task updated successfully.'
                ], 200);
            }
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST REST API: Reschedule an uncompleted task from today to an explicit future date.
     * Preserves completed work and updates power_planner.
     */
    public function rescheduleTodayTask(\WP_REST_Request $request): \WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $this->extractRequestParams($request);
        $targetStudentId = $this->resolveTargetStudentId($request, $studentId);
        if (!$this->checkAccess($studentId, $targetStudentId, 'dashboard', 'POST')) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $taskId = !empty($params['task_id']) ? sanitize_text_field((string)$params['task_id']) : null;
        $targetDate = !empty($params['target_date']) ? sanitize_text_field((string)$params['target_date']) : null;

        if (!$taskId || !$targetDate) {
            return new \WP_REST_Response(['error' => 'Missing task_id or target_date parameter.'], 400);
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
            return new \WP_REST_Response(['error' => 'Invalid target_date format. Expected YYYY-MM-DD.'], 400);
        }

        $dateParts = explode('-', $targetDate);
        $year = (int)$dateParts[0];
        $month = (int)$dateParts[1];
        $day = (int)$dateParts[2];
        if (!checkdate($month, $day, $year)) {
            return new \WP_REST_Response(['error' => 'Impossible calendar date. Date does not exist.'], 400);
        }

        $todayStr = wp_date('Y-m-d');
        if ($targetDate < $todayStr) {
            return new \WP_REST_Response(['error' => 'Cannot reschedule task to a past date.'], 400);
        }

        try {
            $toolRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
            $stateObj = $toolRepo->getCurrentState($targetStudentId, 'power_planner', 'default');
            $data = $stateObj ? ($stateObj->data_decoded ?? json_decode($stateObj->data ?? '', true)) : null;
            if (!$data) {
                return new \WP_REST_Response(['error' => 'No active planner found for student.'], 404);
            }
            
            // Support batch rescheduling of all uncompleted tasks
            if ($taskId === 'all_uncompleted') {
                $todayBlocks = $data['planner'][$todayStr]['blocks'] ?? [];
                $uncompletedBlocks = [];
                $remainingTodayBlocks = [];
                foreach ($todayBlocks as $blk) {
                    $isCompleted = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                    if (!$isCompleted) {
                        $uncompletedBlocks[] = $blk;
                    } else {
                        $remainingTodayBlocks[] = $blk;
                    }
                }
                if (empty($uncompletedBlocks)) {
                    // Check if tasks were already moved to target date (idempotent retry)
                    $alreadyMovedCount = 0;
                    if (!empty($data['planner'][$targetDate]['blocks']) && is_array($data['planner'][$targetDate]['blocks'])) {
                        $alreadyMovedCount = count($data['planner'][$targetDate]['blocks']);
                    }
                    if ($alreadyMovedCount > 0) {
                        return new \WP_REST_Response([
                            'success'     => true,
                            'message'     => "Tasks are already rescheduled for {$targetDate}. Completed work preserved.",
                            'count'       => $alreadyMovedCount,
                            'new_date'    => $targetDate,
                            'idempotent'  => true
                        ], 200);
                    }
                    return new \WP_REST_Response(['error' => 'No uncompleted tasks found to reschedule.'], 400);
                }
                $data['planner'][$todayStr]['blocks'] = $remainingTodayBlocks;
                if (!isset($data['planner'][$targetDate])) {
                    $targetTs = strtotime($targetDate);
                    $data['planner'][$targetDate] = [
                        'blocks' => [],
                        'day'    => date('l', $targetTs)
                    ];
                }
                if (!isset($data['planner'][$targetDate]['blocks']) || !is_array($data['planner'][$targetDate]['blocks'])) {
                    $data['planner'][$targetDate]['blocks'] = [];
                }
                $existingTargetIds = [];
                foreach ($data['planner'][$targetDate]['blocks'] as $eb) {
                    if (!empty($eb['id'])) {
                        $existingTargetIds[$eb['id']] = true;
                    }
                }
                foreach ($uncompletedBlocks as $blk) {
                    $blkId = $blk['id'] ?? '';
                    if ($blkId && isset($existingTargetIds[$blkId])) {
                        continue; // Do not duplicate
                    }
                    $blk['day'] = date('l', strtotime($targetDate));
                    $data['planner'][$targetDate]['blocks'][] = $blk;
                    if ($blkId) {
                        $existingTargetIds[$blkId] = true;
                    }
                }
                $currentRev = (int)($data['revision'] ?? 0);
                $data['revision'] = $currentRev + 1;
                $toolRepo->saveState($targetStudentId, 'power_planner', 'default', $data, 'active', 0.0, [
                    'expected_revision' => $currentRev
                ]);
                return new \WP_REST_Response([
                    'success'     => true,
                    'message'     => count($uncompletedBlocks) . " tasks successfully rescheduled to {$targetDate}. Completed work preserved.",
                    'count'       => count($uncompletedBlocks),
                    'new_date'    => $targetDate
                ], 200);
            }

            $targetBlock = null;
            $remainingTodayBlocks = [];
            $todayBlocks = $data['planner'][$todayStr]['blocks'] ?? [];

            foreach ($todayBlocks as $blk) {
                if (($blk['id'] ?? '') === $taskId) {
                    $isCompleted = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                    if ($isCompleted) {
                        return new \WP_REST_Response(['error' => 'Completed work must be preserved and cannot be rescheduled.'], 400);
                    }
                    $targetBlock = $blk;
                } else {
                    $remainingTodayBlocks[] = $blk;
                }
            }

            if (!$targetBlock) {
                // Check if task is already on target date (idempotent retry)
                $alreadyMoved = false;
                if (!empty($data['planner'][$targetDate]['blocks']) && is_array($data['planner'][$targetDate]['blocks'])) {
                    foreach ($data['planner'][$targetDate]['blocks'] as $b) {
                        if (($b['id'] ?? '') === $taskId) {
                            $alreadyMoved = true;
                            break;
                        }
                    }
                }
                if ($alreadyMoved) {
                    return new \WP_REST_Response([
                        'success'     => true,
                        'message'     => "Task is already scheduled for {$targetDate}.",
                        'task_id'     => $taskId,
                        'new_date'    => $targetDate,
                        'idempotent'  => true
                    ], 200);
                }
                return new \WP_REST_Response(['error' => 'Task not found in today\'s plan.'], 404);
            }

            // Update blocks for today
            $data['planner'][$todayStr]['blocks'] = $remainingTodayBlocks;

            // Ensure destination day structure exists
            if (!isset($data['planner'][$targetDate])) {
                $targetTs = strtotime($targetDate);
                $data['planner'][$targetDate] = [
                    'blocks' => [],
                    'day'    => date('l', $targetTs)
                ];
            }
            if (!isset($data['planner'][$targetDate]['blocks']) || !is_array($data['planner'][$targetDate]['blocks'])) {
                $data['planner'][$targetDate]['blocks'] = [];
            }

            // Append moved block only if not already present on target date
            $existsInTarget = false;
            foreach ($data['planner'][$targetDate]['blocks'] as $b) {
                if (($b['id'] ?? '') === $taskId) {
                    $existsInTarget = true;
                    break;
                }
            }
            if (!$existsInTarget) {
                $targetBlock['day'] = date('l', strtotime($targetDate));
                $data['planner'][$targetDate]['blocks'][] = $targetBlock;
            }

            // Persist through power_planner state with atomic expected_revision
            $currentRev = (int)($data['revision'] ?? 0);
            $data['revision'] = $currentRev + 1;
            $toolRepo->saveState($targetStudentId, 'power_planner', 'default', $data, 'active', 0.0, [
                'expected_revision' => $currentRev
            ]);

            return new \WP_REST_Response([
                'success'     => true,
                'message'     => "Task successfully rescheduled to {$targetDate}.",
                'task_id'     => $taskId,
                'new_date'    => $targetDate
            ], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }
}
