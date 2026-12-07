<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Rewire;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rewire\RewireWorkspaceService;
use Exception;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for REWIRE Mindset Home, Workspace & Logs (Slice 6).
 *
 * Enforces:
 * - Strict parent and mentor zero-leakage privacy isolation (403 on parent / mentor access).
 * - Monotonic revisions with stale-tab conflict detection (409 Conflict).
 * - Idempotent action_id replay with action_receipts and payload_hash checks.
 * - Non-judgmental, student-centered orientation.
 */
class RewireWorkspaceController
{
    protected RewireWorkspaceService $service;
    protected ?AuthorizationService $auth;
    protected View $view;

    public function __construct(
        ?RewireWorkspaceService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->service = $service ?? new RewireWorkspaceService(null, null, $this->auth);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(CNM_DASHBOARD_DIR . 'templates'));
    }

    protected function fail(Throwable $e): WP_REST_Response
    {
        $code = ($e->getCode() >= 400 && $e->getCode() <= 503) ? (int)$e->getCode() : 403;
        $res = ['success' => false, 'error' => $e->getMessage(), 'code' => $code];
        if (strpos($e->getMessage(), 'expired') !== false || strpos($e->getMessage(), 'trial') !== false) {
            $res['error_code'] = 'trial_expired_upgrade_required';
        }
        return new WP_REST_Response($res, $code);
    }

    /**
     * Resolve target student ID safely.
     *
     * @param WP_REST_Request|null $request
     * @param int $currentUserId
     * @return int
     */
    protected function resolveTargetStudentId(?WP_REST_Request $request, int $currentUserId): int
    {
        if ($request) {
            $target = (int) ($request->get_param('student_id') ?: $request->get_param('target_student_id') ?: 0);
            if ($target > 0) {
                return $target;
            }
        }

        if (isset($_GET['student_id']) && (int)$_GET['student_id'] > 0) {
            return (int)$_GET['student_id'];
        }

        return $currentUserId;
    }

    /**
     * Extract options (action_id, expected_revision) from request.
     *
     * @param WP_REST_Request $request
     * @param array $body
     * @return array
     */
    protected function extractMutationOptions(WP_REST_Request $request, array $body): array
    {
        $options = [];

        // Action identity
        $headerActionId = $request->get_header('idempotency-key') ?: $request->get_header('x-action-id');
        $actionId = $headerActionId ?: ($body['action_id'] ?? $body['idempotency_key'] ?? '');
        if (!empty($actionId)) {
            $options['action_id'] = sanitize_text_field((string)$actionId);
        }

        // Stale-tab revision check
        $headerRev = $request->get_header('x-expected-revision');
        if ($headerRev !== null && $headerRev !== '') {
            $options['expected_revision'] = (int) $headerRev;
        } elseif (isset($body['expected_revision']) && $body['expected_revision'] !== null && $body['expected_revision'] !== '') {
            $options['expected_revision'] = (int) $body['expected_revision'];
        }

        return $options;
    }

    /**
     * Format a successful mutation response with action receipt.
     *
     * @param array $data
     * @param array $options
     * @param int $defaultStatus
     * @return WP_REST_Response
     */
    protected function buildMutationResponse(array $data, array $options, int $defaultStatus = 200): WP_REST_Response
    {
        $actionId = $options['action_id'] ?? '';
        $isReplay = !empty($data['idempotent_replay']);

        $receipt = null;
        if ($actionId !== '') {
            $receipt = [
                'action_id' => $actionId,
                'status' => $isReplay ? 'replayed' : 'applied',
                'occurred_at' => current_time('mysql'),
            ];
        }

        $res = [
            'success' => true,
            'data' => $data,
        ];

        if ($receipt !== null) {
            $res['action_receipt'] = $receipt;
        }

        if ($isReplay) {
            $res['idempotent_replay'] = true;
        }

        $status = $isReplay ? 200 : $defaultStatus;
        return new WP_REST_Response($res, $status);
    }

    /**
     * Web Route: GET /dashboard/rewire
     * Mindset Home & Workspace.
     */
    public function showWorkspaceWeb(): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rewire'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_mvd');
        } catch (Throwable $e) {
            $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
            $user = wp_get_current_user();
            $roles = $user ? (array) $user->roles : [];
            $isParentOrMentor = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true) || in_array('mentor', $roles, true) || in_array('tutor', $roles, true);

            if ($isParentOrMentor || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
                wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
            }

            if (function_exists('status_header')) {
                status_header(403);
            }
            $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
                ? cnm_render_pro_upgrade_gate_html([
                    'program'              => 'rewire',
                    'subtool_title'        => 'REWIRE Mindset Workspace',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM REWIRE · Mindset Workspace',
                'breadcrumb'    => 'REWIRE / Mindset Workspace',
                'active_target' => 'rewire_home',
                'context'       => 'rewire',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $payload = $this->service->getWorkspacePayload($currentUserId, $targetStudentId);

        $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($targetStudentId, 'rewire', 'rewire_mvd', false) : [];
        $isTrialExpiredReadonly = !empty($payload['is_trial_expired_readonly']) || (($eval['tier'] ?? '') === 'trial_expired_readonly');

        $innerContent = $this->view->render('rewire/workspace', [
            'payload'                   => $payload,
            'studentId'                 => $targetStudentId,
            'is_trial_expired_readonly' => $isTrialExpiredReadonly,
            'can_edit'                  => $isTrialExpiredReadonly ? false : true,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content' => $innerContent,
            'title' => 'CNM REWIRE · Mindset Workspace',
            'breadcrumb' => 'REWIRE / Mindset Workspace',
            'active_target' => 'rewire_home',
            'context' => 'rewire',
            'studentId' => $targetStudentId,
        ]);
        echo $html;
        return $html;
    }

    /**
     * Web Route: GET /dashboard/rewire/logs
     * Dedicated Mindset Logs (Critic Log, Learning Ledger, Daily Win Log).
     */
    public function showLogsWeb(): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rewire/logs'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_logs');
        } catch (Throwable $e) {
            $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
            $user = wp_get_current_user();
            $roles = $user ? (array) $user->roles : [];
            $isParentOrMentor = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true) || in_array('mentor', $roles, true) || in_array('tutor', $roles, true);

            if ($isParentOrMentor || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
                wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
            }

            if (function_exists('status_header')) {
                status_header(403);
            }
            $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
                ? cnm_render_pro_upgrade_gate_html([
                    'program'              => 'rewire',
                    'subtool_title'        => 'REWIRE Reflective Logs',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM REWIRE · Mindset Logs',
                'breadcrumb'    => 'REWIRE / Mindset Logs',
                'active_target' => 'logs',
                'context'       => 'rewire',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $logsData = $this->service->getLogs($currentUserId, $targetStudentId);
        $prompts = $this->service->getCurriculumPrompts();

        $innerContent = $this->view->render('rewire/logs', [
            'logs' => $logsData,
            'prompts' => $prompts,
            'studentId' => $targetStudentId,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content' => $innerContent,
            'title' => 'CNM REWIRE · Mindset Logs',
            'breadcrumb' => 'REWIRE / Mindset Logs',
            'active_target' => 'logs',
            'context' => 'rewire',
            'studentId' => $targetStudentId,
        ]);
        echo $html;
        return $html;
    }

    /**
     * REST: GET /wp-json/cnm-dashboard/v1/rewire/workspace
     */
    public function getWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        try {
            $payload = $this->service->getWorkspacePayload($currentUserId, $targetStudentId);
            return new WP_REST_Response(['success' => true, 'data' => $payload], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/workspace/save
     */
    public function saveWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = $request->get_json_params() ?: $request->get_body_params();

        if (empty($body) || !is_array($body)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Invalid or empty request payload.'], 400);
        }

        $options = $this->extractMutationOptions($request, $body);

        try {
            $saved = $this->service->saveWorkspace($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/script-reflection
     */
    public function saveScriptReflection(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $saved = $this->service->saveInnerScript($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/self-definition
     */
    public function saveSelfDefinition(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $saved = $this->service->saveSelfDefinition($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/mvd-settings
     */
    public function saveMvdSettings(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $saved = $this->service->updateMvd($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: GET /wp-json/cnm-dashboard/v1/rewire/logs
     */
    public function getLogs(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        try {
            $logs = $this->service->getLogs($currentUserId, $targetStudentId);
            return new WP_REST_Response(['success' => true, 'data' => $logs], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/critic-log
     */
    public function saveCriticLog(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $entry = $this->service->addCriticLog($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($entry, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/learning-ledger
     */
    public function saveLearningLedger(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $entry = $this->service->addLearningLedgerEntry($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($entry, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/learning-ledger/status
     */
    public function updateLearningLedgerStatus(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        $entryId = (string)($body['entry_id'] ?? '');
        $status = (string)($body['status'] ?? 'reviewed');
        if (!empty($body['verified_recheck']) || !empty($body['self_verified'])) {
            $options['self_verified'] = true;
        }

        try {
            $updated = $this->service->updateLearningLedgerStatus($currentUserId, $targetStudentId, $entryId, $status, $options);
            return $this->buildMutationResponse($updated, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /wp-json/cnm-dashboard/v1/rewire/win-log
     */
    public function saveWinLog(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $entry = $this->service->addDailyWin($currentUserId, $targetStudentId, $body, $options);
            return $this->buildMutationResponse($entry, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
