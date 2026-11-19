<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use WP_REST_Request;
use WP_REST_Response;

class RefocusPlanController {
    protected PlanJourneyService $service;
    protected ?AuthorizationService $auth;

    public function __construct(?PlanJourneyService $service = null, ?AuthorizationService $auth = null) {
        $this->service = $service ?: new PlanJourneyService();
        $this->auth = $auth ?: (class_exists(AuthorizationService::class) ? cnm_app(AuthorizationService::class) : null);
    }

    /**
     * Resolve target student ID and authorize access.
     *
     * @param WP_REST_Request $request
     * @param string $actionType 'read' or 'write'
     * @return array [int $targetStudentId, ?WP_REST_Response $errorResponse]
     */
    protected function authorizeRequest(WP_REST_Request $request, string $actionType = 'read'): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [0, new WP_REST_Response(['error' => 'Authentication required.'], 401), false];
        }

        $user = wp_get_current_user();
        $isParentRole = $user && in_array('parent', (array)$user->roles, true);

        // Parents are strictly read-only across all student planning workflows
        if ($isParentRole && $actionType === 'write') {
            return [0, new WP_REST_Response(['error' => 'Parent accounts have read-only visibility into student planning.'], 403), true];
        }

        $targetStudentId = (int)$request->get_param('target_student_id');
        if ($targetStudentId <= 0) {
            $targetStudentId = (int)$request->get_param('student_id');
        }

        // If parent didn't explicitly specify target_student_id on read, resolve from mapping
        if ($targetStudentId <= 0 && $isParentRole) {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $targetStudentId = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT student_id FROM {$table} WHERE parent_id = %d LIMIT 1",
                $currentUserId
            ));
        }

        if ($targetStudentId <= 0) {
            $targetStudentId = $currentUserId;
        }

        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || ($this->auth && $this->auth->hasRole('administrator'));
        $isSelf = ($currentUserId === $targetStudentId);
        $isParent = $isParentRole;

        if (!$isAdmin && !$isSelf) {
            if ($this->auth && method_exists($this->auth, 'isParentOf')) {
                $isParent = $this->auth->isParentOf($currentUserId, $targetStudentId);
            } else {
                global $wpdb;
                $table = $wpdb->prefix . 'cnm_parent_student_mappings';
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                    $currentUserId,
                    $targetStudentId
                ));
                $isParent = !empty($row);
            }

            if (!$isParent) {
                return [0, new WP_REST_Response(['error' => 'Access denied.'], 403), false];
            }
        }

        // Role verification for self caller: must have student/subscriber or administrator rights
        if ($isSelf && !$isAdmin) {
            $isStudentOrSub = in_array('student', (array)$user->roles, true) || in_array('subscriber', (array)$user->roles, true);
            if (!$isStudentOrSub) {
                return [0, new WP_REST_Response(['error' => 'Access denied: student account required.'], 403), false];
            }
        }

        // Enforce active REFOCUS product entitlement on target student for non-admins
        if (!$isAdmin) {
            $hasRefocus = false;
            if ($this->auth && method_exists($this->auth, 'hasStudentProductAccess')) {
                $hasRefocus = $this->auth->hasStudentProductAccess($targetStudentId, 'refocus');
            } elseif (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class)) {
                $entRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) : new \CNM\Dashboard\Database\EntitlementRepository();
                $hasRefocus = $entRepo->hasAccess($targetStudentId, 'refocus');
            }

            if (!$hasRefocus) {
                return [
                    $targetStudentId,
                    new WP_REST_Response([
                        'status'     => 'restricted',
                        'error_code' => 'entitlement_required',
                        'error'      => 'Active REFOCUS program entitlement is required to access planning tools.',
                    ], 403),
                    $isParent && !$isSelf
                ];
            }
        }

        // Double-check: Parents are strictly read-only
        if ($isParent && $actionType === 'write') {
            return [0, new WP_REST_Response(['error' => 'Parent accounts have read-only visibility into student planning.'], 403), true];
        }

        return [$targetStudentId, null, $isParent && !$isSelf];
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/plan/full
     */
    public function getFullPlan(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParent] = $this->authorizeRequest($request, 'read');
        if ($err) return $err;

        $weekKey = $request->get_param('week_key') ? sanitize_text_field((string)$request->get_param('week_key')) : null;
        $date = $request->get_param('date') ? sanitize_text_field((string)$request->get_param('date')) : null;

        try {
            $data = $this->service->getFullPlan($targetStudentId, $weekKey, $date);
            if ($isParent) {
                $data = PlanJourneyService::filterPlanForParent($data);
            }
            return new WP_REST_Response($data, 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Unable to load plan data.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/create
     */
    public function createTask(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();

        try {
            $result = $this->service->createTask($targetStudentId, $payload);
            return new WP_REST_Response($result, !empty($result['already_existed']) ? 200 : 201);
        } catch (StalePlannerConflictException $e) {
            $conflictMeta = $e->getCurrentData();
            $isActionMismatch = is_array($conflictMeta) && ($conflictMeta['conflict_reason'] ?? '') === 'action_payload_mismatch';
            return new WP_REST_Response([
                'status'           => 'conflict',
                'error_code'       => $isActionMismatch ? 'create_already_committed_modified_draft' : 'revision_conflict',
                'error'            => $e->getMessage(),
                'committed_task'   => $isActionMismatch ? ($conflictMeta['committed_task'] ?? null) : null,
                'current_revision' => $e->getCurrentRevision(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to create task.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/update
     */
    public function updateTask(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();

        try {
            $result = $this->service->updateTask($targetStudentId, $payload);
            return new WP_REST_Response($result, 200);
        } catch (StalePlannerConflictException $e) {
            return new WP_REST_Response([
                'status'           => 'conflict',
                'error_code'       => 'revision_conflict',
                'error'            => $e->getMessage(),
                'current_revision' => $e->getCurrentRevision(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to update task.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/complete
     */
    public function recordCompletion(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $taskId = !empty($payload['task_id']) ? sanitize_text_field((string)$payload['task_id']) : '';
        $date = !empty($payload['date']) ? sanitize_text_field((string)$payload['date']) : wp_date('Y-m-d');
        $note = !empty($payload['completion_note']) ? (string)$payload['completion_note'] : '';
        $confirmed = !empty($payload['confirmed_condition']);

        if (empty($taskId)) {
            return new WP_REST_Response(['error' => 'Missing task_id.'], 400);
        }

        try {
            $result = $this->service->recordCompletion($targetStudentId, $taskId, $date, $note, $confirmed);
            return new WP_REST_Response($result, 200);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to record completion.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/reopen
     */
    public function reopenTask(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $taskId = !empty($payload['task_id']) ? sanitize_text_field((string)$payload['task_id']) : '';
        $date = !empty($payload['date']) ? sanitize_text_field((string)$payload['date']) : wp_date('Y-m-d');

        if (empty($taskId)) {
            return new WP_REST_Response(['error' => 'Missing task_id.'], 400);
        }

        try {
            $result = $this->service->reopenTask($targetStudentId, $taskId, $date);
            return new WP_REST_Response($result, 200);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to reopen task.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/reschedule
     */
    public function rescheduleTask(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $taskId = !empty($payload['task_id']) ? sanitize_text_field((string)$payload['task_id']) : '';
        $currentDate = !empty($payload['current_date']) ? sanitize_text_field((string)$payload['current_date']) : (!empty($payload['date']) ? sanitize_text_field((string)$payload['date']) : wp_date('Y-m-d'));
        $targetDate = !empty($payload['target_date']) ? sanitize_text_field((string)$payload['target_date']) : '';

        if (empty($taskId) || empty($targetDate)) {
            return new WP_REST_Response(['error' => 'Missing task_id or target_date.'], 400);
        }

        try {
            $result = $this->service->rescheduleTask($targetStudentId, $taskId, $currentDate, $targetDate);
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to reschedule task.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/task/cancel
     */
    public function cancelTask(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $taskId = !empty($payload['task_id']) ? sanitize_text_field((string)$payload['task_id']) : '';
        $date = !empty($payload['date']) ? sanitize_text_field((string)$payload['date']) : wp_date('Y-m-d');
        $action = !empty($payload['action']) ? sanitize_text_field((string)$payload['action']) : 'cancel';

        if (empty($taskId)) {
            return new WP_REST_Response(['error' => 'Missing task_id.'], 400);
        }

        try {
            $result = $this->service->cancelOrDeleteTask($targetStudentId, $taskId, $date, $action);
            return new WP_REST_Response($result, 200);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to cancel task.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/roadmap/save
     */
    public function saveRoadmap(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();

        try {
            $result = $this->service->saveRoadmap($targetStudentId, $payload);
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to save roadmap.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/review/save
     */
    public function saveWeeklyReview(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $weekKey = !empty($payload['week_key']) ? sanitize_text_field((string)$payload['week_key']) : '';
        $isShared = !empty($payload['is_shared']) || !empty($payload['share_with_mentor']);

        if (empty($weekKey)) {
            return new WP_REST_Response(['error' => 'Missing week_key.'], 400);
        }

        try {
            $result = $this->service->saveWeeklyReview($targetStudentId, $weekKey, $payload, $isShared);
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to save weekly review.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/plan/availability/save
     */
    public function saveAvailability(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeRequest($request, 'write');
        if ($err) return $err;

        $payload = $request->get_json_params() ?: $request->get_body_params();
        $weeklyHours = isset($payload['weekly_availability_hours']) ? (float)$payload['weekly_availability_hours'] : 28.5;
        $dailyHours = is_array($payload['daily_availability_hours'] ?? null) ? $payload['daily_availability_hours'] : [];

        try {
            $result = $this->service->saveAvailability($targetStudentId, $weeklyHours, $dailyHours);
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => 'Failed to save availability.'], 500);
        }
    }
}
