<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\DailyMissionsService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Exceptions\StalePlannerConflictException;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Daily Missions v1.
 *
 * Operates strictly over the canonical `wp_cnm_universal_tool_states`
 * (`tool_type = 'power_planner'`, `tool_key = 'default'`) schedule store.
 *
 * Enforces:
 * - Server-side authentication (401), student ownership, verified parent read-only
 *   delegation, strict write refusal for parents & foreign students (403), and
 *   active `refocus` entitlement (403).
 * - Zero database mutations on GET / day navigation / reload.
 * - Optimistic concurrency (`expected_revision` -> HTTP 409 with authoritative view),
 *   idempotent create & outcome replay (`action_id` + SHA-256 payload fingerprint),
 *   and distinct HTTP 503 retryable outage responses.
 */
class RefocusDailyMissionsController
{
    protected DailyMissionsService $missionsService;
    protected PlanJourneyService $planService;
    protected RefocusHomeService $homeService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?DailyMissionsService $missionsService = null,
        ?PlanJourneyService $planService = null,
        ?RefocusHomeService $homeService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->missionsService = $missionsService ?? new DailyMissionsService($planService);
        $this->planService = $planService ?? $this->missionsService->getPlanJourneyService();
        $this->homeService = $homeService ?? new RefocusHomeService();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
     * Authorize Daily Missions read or write access.
     *
     * @return array{0:int,1:?WP_REST_Response,2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeAccess(?WP_REST_Request $request = null, bool $requireWrite = false): array
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'authentication_required',
                    'error'      => 'Authentication required.',
                ], 401),
                false,
            ];
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth !== null && $this->auth->hasRole('administrator'));
        $isParentRole = in_array('parent', $roles, true);

        // Parents have strictly read-only visibility across all student planning & execution views
        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'error'      => 'Parent accounts have read-only access and cannot modify student Daily Missions.',
                ], 403),
                true,
            ];
        }

        $params = $request !== null ? $this->extractParams($request) : [];
        $requestedStudentId = 0;
        if ($request !== null) {
            $requestedStudentId = (int) (
                $params['target_student_id']
                ?? ($params['student_id']
                    ?? ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0))
            );
        } else {
            if (isset($_GET['target_student_id'])) {
                $requestedStudentId = (int) $_GET['target_student_id'];
            } elseif (isset($_GET['student_id'])) {
                $requestedStudentId = (int) $_GET['student_id'];
            }
        }

        if ($requestedStudentId <= 0 && $isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $switchedId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switchedId > 0) {
                $requestedStudentId = $switchedId;
            }
        }

        if ($requestedStudentId <= 0 && $isParentRole && !$isAdmin) {
            global $wpdb;
            $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
            $mappedIds = $wpdb->get_col($wpdb->prepare(
                "SELECT student_id FROM {$mapTable} WHERE parent_id = %d",
                $currentUserId
            )) ?: [];
            if (count($mappedIds) === 1) {
                $requestedStudentId = (int) $mappedIds[0];
            } else {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied: valid linked student required.',
                    ], 403),
                    true,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf = ($targetStudentId === $currentUserId);
        $isParentViewer = false;

        if (!$isAdmin && !$isSelf) {
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'write_forbidden',
                        'error'      => 'Forbidden: you cannot modify another student\'s missions.',
                    ], 403),
                    $isParentRole,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('daily_missions')) {
                if ($this->auth !== null && method_exists($this->auth, 'isParentOf')) {
                    $isVerifiedParent = $this->auth->isParentOf($currentUserId, $targetStudentId);
                } else {
                    global $wpdb;
                    $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                    $row = $wpdb->get_var($wpdb->prepare(
                        "SELECT mapping_id FROM {$mapTable} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                        $currentUserId,
                        $targetStudentId
                    ));
                    $isVerifiedParent = !empty($row);
                }
            }

            if (!$isVerifiedParent) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied.',
                    ], 403),
                    false,
                ];
            }
            $isParentViewer = true;
        } elseif (!$isAdmin && $isSelf) {
            $isStudent = in_array('student', $roles, true)
                || user_can($currentUserId, 'cnm_view_student_dashboard')
                || ($this->auth !== null && $this->auth->hasRole('student'));
            if (!$isStudent) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied: student workspace permissions required.',
                    ], 403),
                    false,
                ];
            }
        }

        // Enforce active REFOCUS entitlement
        $hasRefocusAccess = $isAdmin
            || ($this->auth !== null
                ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')
                : false);

        if (!$hasRefocusAccess) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'daily_missions', $requireWrite)
                : ['allowed' => false];
            if (!empty($subtoolAccess['allowed'])) {
                $hasRefocusAccess = true;
            } else {
                $errCode = $subtoolAccess['error_code'] ?? 'entitlement_required';
                $errMsg = !empty($subtoolAccess['is_read_only'])
                    ? 'Your 7-day free trial has ended. Upgrading to REFOCUS Pro unlocks editing.'
                    : 'Active REFOCUS program entitlement is required to access Daily Missions.';
                return [
                    $targetStudentId,
                    new WP_REST_Response([
                        'status'     => 'restricted',
                        'error_code' => $errCode,
                        'error'      => $errMsg,
                    ], 403),
                    $isParentViewer,
                ];
            }
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * Consume disposable fixture transient failure if armed for `$operation`.
     * Strictly gated on `cnm_is_test_fixture` user meta.
     */
    protected function consumeFixtureFailureIfArmed(int $studentId, string $operation): ?string
    {
        if ($studentId <= 0 || empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            return null;
        }
        $transientKey = 'cnm_test_dm_fail_' . $studentId;
        $cfg = get_transient($transientKey);
        if (!is_array($cfg) || (int) ($cfg['remaining'] ?? 0) <= 0) {
            return null;
        }

        $armedOp = !empty($cfg['operation'])
            ? strtolower(trim((string) $cfg['operation']))
            : 'write';

        $matches = false;
        if (str_ends_with($operation, '_post_commit')) {
            $matches = ($armedOp === $operation);
        } elseif ($armedOp === 'any' || $armedOp === 'all' || $armedOp === $operation) {
            $matches = true;
        } elseif ($armedOp === 'write' && $operation !== 'read' && !str_ends_with($armedOp, '_post_commit')) {
            $matches = true;
        }

        if (!$matches) {
            return null;
        }

        $remaining = (int) $cfg['remaining'] - 1;
        if ($remaining <= 0) {
            delete_transient($transientKey);
        } else {
            $cfg['remaining'] = $remaining;
            set_transient($transientKey, $cfg, 180);
        }

        return !empty($cfg['message'])
            ? (string) $cfg['message']
            : 'Temporary Daily Missions service outage. Your unsaved draft is preserved.';
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function extractViewOptions(array $params, bool $isParentViewer): array
    {
        $selectedDate = '';
        if (!empty($params['view_date'])) {
            $selectedDate = sanitize_text_field((string) $params['view_date']);
        } elseif (!empty($params['selected_date'])) {
            $selectedDate = sanitize_text_field((string) $params['selected_date']);
        } elseif (!empty($params['date'])) {
            $selectedDate = sanitize_text_field((string) $params['date']);
        }

        $highlightTask = '';
        if (!empty($params['highlight_task'])) {
            $highlightTask = sanitize_text_field((string) $params['highlight_task']);
        }

        return [
            'is_parent_viewer' => $isParentViewer,
            'selected_date'    => $selectedDate,
            'highlight_task'   => $highlightTask,
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function safeLoadViewModel(int $studentId, array $params, bool $isParentViewer): ?array
    {
        try {
            return $this->missionsService->getDailyMissionsViewModel(
                $studentId,
                $this->extractViewOptions($params, $isParentViewer)
            );
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/daily-missions
     * Pure read-only endpoint: zero DB writes.
     */
    public function getDailyMissionsData(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);
        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'read');
        if ($simReadErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_read_unavailable',
                'error'      => $simReadErr,
            ], 503);
        }

        try {
            $vm = $this->missionsService->getDailyMissionsViewModel(
                $targetStudentId,
                $this->extractViewOptions($params, $isParentViewer)
            );
            return new WP_REST_Response([
                'status'        => 'ok',
                'missions_view' => $vm,
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_read_unavailable',
                'error'      => 'Daily Missions could not be loaded right now. Your saved plan is untouched.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/create
     */
    public function createTask(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'create');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        try {
            $result = $this->planService->createTask($targetStudentId, $payload);
            $simLostRespErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'create_post_commit');
            if ($simLostRespErr !== null) {
                return new WP_REST_Response([
                    'status'     => 'unavailable',
                    'retryable'  => true,
                    'error_code' => 'missions_write_unavailable',
                    'error'      => $simLostRespErr,
                ], 503);
            }

            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);
            $httpCode = !empty($result['already_existed']) ? 200 : 201;

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), $httpCode);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save new mission right now. Your draft is preserved—please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/update
     */
    public function updateTask(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'update');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        try {
            $result = $this->planService->updateTask($targetStudentId, $payload);
            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (RuntimeException $e) {
            if (stripos($e->getMessage(), 'not found') !== false) {
                return new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'task_not_found',
                    'error'      => $e->getMessage(),
                ], 404);
            }
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save your changes right now. Your edits are preserved—please retry.',
            ], 503);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save your changes right now. Your edits are preserved—please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/outcome
     * Records Completed, Partially completed, Blocked, or Couldn't start.
     */
    public function recordOutcome(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'outcome');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        try {
            $result = $this->planService->recordMissionOutcome($targetStudentId, $payload);
            $simLostRespErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'outcome_post_commit');
            if ($simLostRespErr !== null) {
                return new WP_REST_Response([
                    'status'     => 'unavailable',
                    'retryable'  => true,
                    'error_code' => 'missions_write_unavailable',
                    'error'      => $simLostRespErr,
                ], 503);
            }

            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (RuntimeException $e) {
            if (stripos($e->getMessage(), 'not found') !== false) {
                return new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'task_not_found',
                    'error'      => $e->getMessage(),
                ], 404);
            }
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save outcome right now. Your draft is preserved—please retry.',
            ], 503);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save outcome right now. Your draft is preserved—please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/reopen
     */
    public function reopenTask(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $taskId = trim(sanitize_text_field((string) ($payload['task_id'] ?? '')));
        if ($taskId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => 'Missing task_id.',
            ], 400);
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'reopen');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        $date = !empty($payload['date']) ? sanitize_text_field((string) $payload['date']) : '';
        $expectedRevision = (isset($payload['expected_revision']) && is_numeric($payload['expected_revision']))
            ? (int) $payload['expected_revision']
            : null;

        try {
            $result = $this->planService->reopenTask($targetStudentId, $taskId, $date, $expectedRevision);
            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (RuntimeException $e) {
            if (stripos($e->getMessage(), 'not found') !== false) {
                return new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'task_not_found',
                    'error'      => $e->getMessage(),
                ], 404);
            }
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not reopen mission right now. Please retry.',
            ], 503);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not reopen mission right now. Please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/remove
     */
    public function removeTask(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $taskId = trim(sanitize_text_field((string) ($payload['task_id'] ?? '')));
        if ($taskId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => 'Missing task_id.',
            ], 400);
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'remove');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        $date = !empty($payload['date']) ? sanitize_text_field((string) $payload['date']) : '';
        $action = (!empty($payload['action']) && $payload['action'] === 'delete') ? 'delete' : 'cancel';
        $expectedRevision = (isset($payload['expected_revision']) && is_numeric($payload['expected_revision']))
            ? (int) $payload['expected_revision']
            : null;

        try {
            $result = $this->planService->cancelOrDeleteTask($targetStudentId, $taskId, $date, $action, $expectedRevision);
            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (RuntimeException $e) {
            if (stripos($e->getMessage(), 'not found') !== false) {
                return new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'task_not_found',
                    'error'      => $e->getMessage(),
                ], 404);
            }
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not remove mission right now. Please retry.',
            ], 503);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not remove mission right now. Please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/task/restore
     */
    public function restoreTask(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'restore');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        try {
            $result = $this->planService->restoreTask($targetStudentId, $payload);
            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not restore mission right now. Please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/daily-missions/availability
     */
    public function saveAvailability(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $payload = $this->extractParams($request);
        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'availability');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => $simErr,
            ], 503);
        }

        try {
            $result = $this->planService->saveAvailabilityAndCommitments($targetStudentId, $payload);
            $vm = $this->safeLoadViewModel($targetStudentId, $payload, $isParentViewer);

            return new WP_REST_Response(array_merge($result, [
                'status'        => 'ok',
                'missions_view' => $vm,
            ]), 200);
        } catch (StalePlannerConflictException $e) {
            return $this->buildConflictResponse($targetStudentId, $payload, $isParentViewer, $e);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'missions_write_unavailable',
                'error'      => 'Could not save availability right now. Your draft is preserved—please retry.',
            ], 503);
        }
    }

    /**
     * Build consistent HTTP 409 conflict response distinguishing modified-draft lost-response reconciliation
     * (`action_payload_mismatch`) from concurrent tab revision conflicts (`revision_conflict`).
     *
     * @param array<string, mixed> $payload
     */
    protected function buildConflictResponse(
        int $studentId,
        array $payload,
        bool $isParentViewer,
        StalePlannerConflictException $e
    ): WP_REST_Response {
        $latestVm = $this->safeLoadViewModel($studentId, $payload, $isParentViewer);
        $conflictMeta = $e->getCurrentData();

        if (is_array($conflictMeta) && ($conflictMeta['conflict_reason'] ?? '') === 'action_payload_mismatch') {
            return new WP_REST_Response([
                'status'           => 'conflict',
                'error_code'       => 'action_already_committed_modified_draft',
                'error'            => 'Your earlier request already saved before the network response was lost, so your newer draft edits have not been saved yet. Review the saved state and click "Apply edited draft" to save your updates.',
                'detail'           => $e->getMessage(),
                'committed_task'   => $conflictMeta['committed_task'] ?? null,
                'current_revision' => $e->getCurrentRevision(),
                'missions_view'    => $latestVm,
            ], 409);
        }

        return new WP_REST_Response([
            'status'           => 'conflict',
            'error_code'       => 'revision_conflict',
            'error'            => 'Your plan was updated in another tab or Weekly Planner session. Latest schedule loaded—review and save your changes.',
            'detail'           => $e->getMessage(),
            'current_revision' => $e->getCurrentRevision(),
            'missions_view'    => $latestVm,
        ], 409);
    }

    /**
     * Web route: GET /dashboard/refocus/daily-missions
     * Performs ZERO database writes.
     */
    public function showDailyMissionsWeb(): void
    {
        if (get_current_user_id() <= 0) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess(null, false);

        if ($errResponse !== null) {
            $errData = $errResponse->get_data();
            $statusCode = $errResponse->get_status();
            status_header($statusCode);
            nocache_headers();

            if (is_array($errData) && ($errData['error_code'] ?? '') === 'entitlement_required') {
                $studentMeta = $this->buildStudentHeaderMeta($targetStudentId ?: get_current_user_id(), $isParentViewer);
                $restrictedEnvelope = [
                    'status'        => 'restricted',
                    'can_edit'      => false,
                    'error_code'    => 'entitlement_required',
                    'error_message' => 'Daily Missions requires an active REFOCUS program entitlement on your account.',
                    'student'       => $studentMeta,
                    'navigation'    => [
                        'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#programs')],
                        'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => false],
                        'groups'            => [],
                        'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#programs')],
                    ],
                    'missions_view' => null,
                ];
                $this->renderTemplate($restrictedEnvelope);
                return;
            }

            wp_die(
                esc_html((string) ($errData['error'] ?? 'Access denied.')),
                'Unauthorized Access',
                ['response' => $statusCode]
            );
        }

        $studentMeta = $this->buildStudentHeaderMeta($targetStudentId, $isParentViewer);
        $navigation = $this->homeService->buildProgramNavigation($targetStudentId, $isParentViewer, 'daily_missions');

        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'read');
        if ($simReadErr !== null) {
            $this->missionsService->setSimulatedFailure('read', $simReadErr);
        }

        try {
            $dateParam = isset($_GET['date']) ? sanitize_text_field((string) $_GET['date']) : '';
            $highlightParam = isset($_GET['highlight_task']) ? sanitize_text_field((string) $_GET['highlight_task']) : '';

            $vm = $this->missionsService->getDailyMissionsViewModel($targetStudentId, [
                'is_parent_viewer' => $isParentViewer,
                'selected_date'    => $dateParam,
                'highlight_task'   => $highlightParam,
            ]);

            $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'daily_missions', false) : [];
            $isTrialExpiredReadonly = (($eval['tier'] ?? '') === 'trial_expired_readonly');

            $envelope = [
                'status'                    => 'ok',
                'can_edit'                  => !$isParentViewer && !$isTrialExpiredReadonly,
                'is_trial_expired_readonly' => $isTrialExpiredReadonly,
                'student'                   => $studentMeta,
                'navigation'                => $navigation,
                'missions_view'             => $vm,
            ];
        } catch (Throwable $e) {
            $envelope = [
                'status'        => 'unavailable',
                'can_edit'      => false,
                'error_code'    => 'missions_read_unavailable',
                'error_message' => 'Daily Missions is temporarily unavailable. Your saved schedule and recorded progress are untouched.',
                'student'       => $studentMeta,
                'navigation'    => $navigation,
                'missions_view' => null,
            ];
        } finally {
            $this->missionsService->clearSimulatedFailures();
        }

        status_header(($envelope['status'] ?? '') === 'unavailable' ? 503 : 200);
        nocache_headers();
        $this->renderTemplate($envelope);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildStudentHeaderMeta(int $studentId, bool $isParentViewer): array
    {
        $userObj = $studentId > 0 ? get_userdata($studentId) : null;
        $displayName = ($userObj && !empty($userObj->display_name))
            ? (string) $userObj->display_name
            : (($userObj && !empty($userObj->user_login)) ? (string) $userObj->user_login : 'Student');

        $parts = preg_split('/\s+/', trim($displayName)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            if ($p !== '') {
                $initials .= strtoupper(mb_substr($p, 0, 1));
            }
        }
        if ($initials === '') {
            $initials = 'ST';
        }

        return [
            'id'             => $studentId,
            'display_name'   => $displayName,
            'initials'       => $initials,
            'is_parent_view' => $isParentViewer,
        ];
    }

    /**
     * @param array<string, mixed> $missionsEnvelope
     */
    protected function renderTemplate(array $missionsEnvelope): void
    {
        $templateData = [
            'missions_envelope'         => $missionsEnvelope,
            'is_trial_expired_readonly' => !empty($missionsEnvelope['is_trial_expired_readonly']),
            'can_edit'                  => !empty($missionsEnvelope['can_edit']),
            'rest_base_url'             => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/daily-missions')),
            'rest_nonce'                => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/daily-missions-page', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/daily-missions-page.php';
        if (file_exists($file)) {
            $missions_envelope = $templateData['missions_envelope'];
            $rest_base_url = $templateData['rest_base_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $body = $request->get_body_params();
        if (is_array($body) && !empty($body)) {
            return $body;
        }
        return $request->get_params();
    }
}
