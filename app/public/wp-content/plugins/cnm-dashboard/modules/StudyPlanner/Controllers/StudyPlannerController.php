<?php
namespace CNM\Dashboard\Modules\StudyPlanner\Controllers;

use CNM\Dashboard\Modules\StudyPlanner\Services\StudyPlannerService;
use CNM\Dashboard\Modules\StudyPlanner\Database\StudyPlannerRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * Controller managing REST endpoints for the Interactive Study Planner.
 */
class StudyPlannerController {
    protected StudyPlannerService $service;
    protected StudyPlannerRepository $repository;
    protected View $view;
    protected AuthorizationService $auth;

    /**
     * Constructor.
     *
     * @param StudyPlannerService    $service
     * @param StudyPlannerRepository $repository
     * @param View                   $view
     * @param AuthorizationService   $auth
     */
    public function __construct(
        StudyPlannerService $service,
        StudyPlannerRepository $repository,
        View $view,
        AuthorizationService $auth
    ) {
        $this->service = $service;
        $this->repository = $repository;
        $this->view = $view;
        $this->auth = $auth;
    }

    /**
     * Helper to verify if the user has dashboard access and target student has authoritative entitlement.
     */
    protected function checkAccess(int $currentUserId, int $targetUserId): bool {
        if ($currentUserId <= 0 || $targetUserId <= 0) {
            return false;
        }

        // Administrators bypass entitlement checks for testing and management
        if (user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || $this->auth->hasRole('administrator')) {
            return true;
        }

        $isSelf = ($currentUserId === $targetUserId);
        $isParent = false;

        if (!$isSelf) {
            $isGet = isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'GET';
            if ($isGet && ($this->auth->hasRole('parent') || current_user_can('cnm_view_parent_dashboard') || user_can($currentUserId, 'parent'))) {
                global $wpdb;
                $table = $wpdb->prefix . 'cnm_parent_student_mappings';
                $mapping = $wpdb->get_row($wpdb->prepare(
                    "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                    $currentUserId,
                    $targetUserId
                ));
                if (!empty($mapping)) {
                    $isParent = true;
                }
            }

            if (!$isParent) {
                return false;
            }
        }

        // Parent must only read and tool must be in allowlist
        if ($isParent) {
            if (!\CNM\Dashboard\Services\Auth\AccessPolicy::isParentVisible('study_planner')) {
                return false;
            }
        }

        // Target student must have active entitlement to study_planner (Refocus)
        return $this->auth->hasToolAccess($targetUserId, 'study_planner');
    }

    /**
     * GET REST API: Load all tasks for a student.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getTasks(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $filters = [
            'subject_tag' => $request->get_param('subject_tag'),
            'status'      => $request->get_param('status'),
            'date_start'  => $request->get_param('date_start'),
            'date_end'    => $request->get_param('date_end')
        ];

        try {
            $tasks = $this->repository->getTasks($targetStudentId, $filters);
            return new WP_REST_Response(['success' => true, 'data' => $tasks], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST REST API: Create a new task.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function createTask(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $targetStudentId = isset($params['student_id']) ? (int) $params['student_id'] : $studentId;

        if (!$this->checkAccess($studentId, $targetStudentId)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        try {
            $taskId = $this->service->createTask($targetStudentId, $params);
            return new WP_REST_Response([
                'success' => true,
                'task_id' => $taskId,
                'message' => 'Planner task created successfully.'
            ], 201);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * PUT REST API: Update task status/progress.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function updateTask(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $taskId = isset($params['task_id']) ? (int) $params['task_id'] : 0;
        $status = isset($params['status']) ? sanitize_text_field($params['status']) : '';
        $completionPercent = isset($params['completion_percent']) ? (float) $params['completion_percent'] : 0.0;

        if (!$taskId || !$status) {
            return new WP_REST_Response(['error' => 'Missing required fields: task_id or status.'], 400);
        }

        try {
            $task = $this->repository->find($taskId);
            if (!$task) {
                return new WP_REST_Response(['error' => 'Task not found.'], 404);
            }

            if (!$this->checkAccess($studentId, (int) $task->student_id)) {
                return new WP_REST_Response(['error' => 'Permission denied.'], 403);
            }

            $success = $this->service->updateTaskStatus((int) $task->student_id, $taskId, $status, $completionPercent);
            return new WP_REST_Response([
                'success' => $success,
                'message' => 'Planner task updated successfully.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * DELETE REST API: Delete task.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function deleteTask(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $taskId = isset($params['task_id']) ? (int) $params['task_id'] : (int) $request->get_param('task_id');

        if (!$taskId) {
            return new WP_REST_Response(['error' => 'Missing required field: task_id.'], 400);
        }

        try {
            $task = $this->repository->find($taskId);
            if (!$task) {
                return new WP_REST_Response(['error' => 'Task not found.'], 404);
            }

            if (!$this->checkAccess($studentId, (int) $task->student_id)) {
                return new WP_REST_Response(['error' => 'Permission denied.'], 403);
            }

            $success = $this->service->deleteTask((int) $task->student_id, $taskId);
            return new WP_REST_Response([
                'success' => $success,
                'message' => 'Planner task deleted successfully.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * POST REST API: Log focus session minutes (Refocus Integration).
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function logFocus(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $taskId = isset($params['task_id']) ? (int) $params['task_id'] : 0;
        $focusSeconds = isset($params['focus_seconds']) ? (int) $params['focus_seconds'] : 0;
        $isCompleted = !empty($params['is_completed']);

        if (!$taskId || !$focusSeconds) {
            return new WP_REST_Response(['error' => 'Missing required fields: task_id or focus_seconds.'], 400);
        }

        try {
            $task = $this->repository->find($taskId);
            if (!$task) {
                return new WP_REST_Response(['error' => 'Task not found.'], 404);
            }

            if (!$this->checkAccess($studentId, (int) $task->student_id)) {
                return new WP_REST_Response(['error' => 'Permission denied.'], 403);
            }

            $success = $this->service->logFocusMinutes((int) $task->student_id, $taskId, $focusSeconds, $isCompleted);
            return new WP_REST_Response([
                'success' => $success,
                'message' => 'Focus session logged to planner task.'
            ], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * GET REST API: Retrieve summary execution metrics for the dashboard.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getMetrics(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId)) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $dateStr = $request->get_param('date') ?: date('Y-m-d');

        try {
            $metrics = $this->repository->getDailyMetricsSummary($targetStudentId, $dateStr);
            return new WP_REST_Response(['success' => true, 'data' => $metrics], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }
}
