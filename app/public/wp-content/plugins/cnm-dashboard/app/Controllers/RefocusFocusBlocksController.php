<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\FocusBlocksService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Exceptions\FocusSessionConflictException;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Focus Blocks v1.
 *
 * Enforces:
 * - Server-side authentication (401), student ownership, verified parent read-only
 *   delegation (stripping distraction notes and personal reflections), strict write
 *   refusal for parents & foreign students (403), and active `refocus` entitlement (403).
 * - Zero database mutations on GET / page open.
 * - Explicit HTTP 409 conflicts (stale revision, second-tab controller guard, overlapping
 *   session, modified final-save draft after lost commit) with authoritative `focus_view`.
 * - Distinct HTTP 503 retryable outage responses on database failures.
 */
class RefocusFocusBlocksController
{
    protected FocusBlocksService $focusService;
    protected RefocusHomeService $homeService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?FocusBlocksService $focusService = null,
        ?RefocusHomeService $homeService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->focusService = $focusService ?? new FocusBlocksService();
        $this->homeService = $homeService ?? new RefocusHomeService();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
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

        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'error'      => 'Parent accounts have read-only access and cannot start or modify Focus Blocks.',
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
                        'error'      => 'Forbidden: you cannot modify another student\'s Focus Blocks.',
                    ], 403),
                    $isParentRole,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('focus_blocks')) {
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

        $hasRefocusAccess = $isAdmin
            || ($this->auth !== null
                ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')
                : false);

        if (!$hasRefocusAccess) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'focus_blocks', $requireWrite)
                : ['allowed' => false];
            if (!empty($subtoolAccess['allowed'])) {
                $hasRefocusAccess = true;
            } else {
                $errCode = $subtoolAccess['error_code'] ?? 'entitlement_required';
                $errMsg = !empty($subtoolAccess['is_read_only'])
                    ? 'Your 7-day free trial has ended. Upgrading to REFOCUS Pro unlocks editing.'
                    : 'Active REFOCUS program entitlement is required to access Focus Blocks.';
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
     * @return array<string, mixed>
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $jsonParams = $request->get_json_params();
        $bodyParams = $request->get_body_params();
        $queryParams = $request->get_query_params();
        return array_merge(
            is_array($queryParams) ? $queryParams : [],
            is_array($bodyParams) ? $bodyParams : [],
            is_array($jsonParams) ? $jsonParams : []
        );
    }

    /**
     * Disposable-fixture failure simulator strictly gated on `cnm_is_test_fixture` user meta.
     */
    protected function consumeFixtureFailureIfArmed(int $studentId, string $operation): ?string
    {
        if ($studentId <= 0 || empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            return null;
        }
        $transientKey = 'cnm_test_fb_fail_' . $studentId;
        $cfg = get_transient($transientKey);
        if (!is_array($cfg) || (int) ($cfg['remaining'] ?? 0) <= 0) {
            return null;
        }

        $armedOp = !empty($cfg['operation']) ? strtolower(trim((string) $cfg['operation'])) : 'write';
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

        $cfg['remaining'] = (int) $cfg['remaining'] - 1;
        if ($cfg['remaining'] <= 0) {
            delete_transient($transientKey);
        } else {
            set_transient($transientKey, $cfg, 300);
        }

        return (string) ($cfg['message'] ?? 'Simulated Focus Blocks temporary service interruption.');
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function extractViewOptions(array $params, bool $isParentViewer): array
    {
        $preset = null;
        if (isset($params['preset']) && is_numeric($params['preset'])) {
            $p = (int) $params['preset'];
            if ($p >= 15 && $p <= 180) {
                $preset = $p;
            }
        }

        $suggestedDuration = 0;
        if (!empty($params['suggested_duration']) && is_numeric($params['suggested_duration'])) {
            $sd = (int) $params['suggested_duration'];
            if ($sd >= 15 && $sd <= 180) {
                $suggestedDuration = $sd;
            }
        }

        return [
            'is_parent_viewer'   => $isParentViewer,
            'focus_task_id'      => isset($params['focus_task_id']) ? sanitize_text_field((string) $params['focus_task_id']) : '',
            'suggested_duration' => $suggestedDuration,
            'preset'             => $preset,
            'return_to'          => isset($params['return_to']) ? sanitize_text_field((string) $params['return_to']) : 'daily_missions',
            'return_date'        => isset($params['return_date']) ? sanitize_text_field((string) $params['return_date']) : '',
            'focus_source'       => isset($params['focus_source']) ? sanitize_text_field((string) $params['focus_source']) : '',
            'tab_id'             => isset($params['tab_id']) ? sanitize_text_field((string) $params['tab_id']) : '',
            'now_utc'            => (!empty($params['now_utc']) && get_current_user_id() > 0 && !empty(get_user_meta(get_current_user_id(), 'cnm_is_test_fixture', true)))
                ? sanitize_text_field((string) $params['now_utc'])
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return ?array<string, mixed>
     */
    protected function safeLoadViewModel(int $studentId, array $params, bool $isParentViewer): ?array
    {
        try {
            return $this->focusService->getFocusBlocksViewModel(
                $studentId,
                $this->extractViewOptions($params, $isParentViewer)
            );
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/focus-blocks
     * Pure read-only endpoint: zero DB writes.
     */
    public function getFocusBlocksData(WP_REST_Request $request): WP_REST_Response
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
                'error_code' => 'focus_read_unavailable',
                'error'      => $simReadErr,
            ], 503);
        }

        try {
            $vm = $this->focusService->getFocusBlocksViewModel(
                $targetStudentId,
                $this->extractViewOptions($params, $isParentViewer)
            );
            return new WP_REST_Response([
                'status'     => 'ok',
                'focus_view' => $vm,
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'focus_read_unavailable',
                'error'      => 'Focus Blocks data is temporarily unavailable. Your recorded study sessions and missions are safe.',
            ], 503);
        }
    }

    /**
     * Shared guarded mutation executor enforcing auth, fixture failure simulation, 400/409/503 contracts.
     */
    protected function executeMutation(WP_REST_Request $request, string $operation, callable $mutationFn): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);
        if (empty($params['now_utc']) || empty(get_user_meta($targetStudentId, 'cnm_is_test_fixture', true))) {
            unset($params['now_utc']);
        }

        $simPreErr = $this->consumeFixtureFailureIfArmed($targetStudentId, $operation);
        if ($simPreErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'focus_service_unavailable',
                'error'      => $simPreErr,
            ], 503);
        }

        try {
            $result = $mutationFn($targetStudentId, $params);

            $simPostCommitErr = $this->consumeFixtureFailureIfArmed($targetStudentId, $operation . '_post_commit');
            if ($simPostCommitErr !== null) {
                return new WP_REST_Response([
                    'status'     => 'unavailable',
                    'retryable'  => true,
                    'error_code' => 'focus_lost_response_after_commit',
                    'error'      => $simPostCommitErr,
                ], 503);
            }

            return new WP_REST_Response(array_merge(['status' => 'ok'], $result), 200);
        } catch (FocusSessionConflictException $ce) {
            $latestView = $this->safeLoadViewModel($targetStudentId, $params, false);
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
                'focus_view' => $latestView,
            ], $ce->getContextData()), 409);
        } catch (InvalidArgumentException $ie) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $ie->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'focus_service_unavailable',
                'error'      => 'Could not save Focus Block update right now. Your progress in this tab is preserved — please retry.',
            ], 503);
        }
    }

    public function startSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'start', fn(int $sid, array $p) => $this->focusService->startSession($sid, $p));
    }

    public function heartbeatSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'heartbeat', fn(int $sid, array $p) => $this->focusService->heartbeatSession($sid, $p));
    }

    public function claimSessionControl(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'claim_control', fn(int $sid, array $p) => $this->focusService->claimSessionControl($sid, $p));
    }

    public function pauseSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'pause', fn(int $sid, array $p) => $this->focusService->pauseSession($sid, $p));
    }

    public function resumeSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'resume', fn(int $sid, array $p) => $this->focusService->resumeSession($sid, $p));
    }

    public function logDistraction(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'distraction', fn(int $sid, array $p) => $this->focusService->logDistraction($sid, $p));
    }

    public function updateSessionObjective(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'objective', fn(int $sid, array $p) => $this->focusService->updateSessionObjective($sid, $p));
    }

    public function resolveUncertainInterval(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'resolve_uncertain', fn(int $sid, array $p) => $this->focusService->resolveUncertainInterval($sid, $p));
    }

    public function extendSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'extend', fn(int $sid, array $p) => $this->focusService->extendSession($sid, $p));
    }

    public function finishSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'finish', fn(int $sid, array $p) => $this->focusService->finishSession($sid, $p));
    }

    public function saveSession(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'save', fn(int $sid, array $p) => $this->focusService->saveSession($sid, $p));
    }

    public function reconcileSavedSessionDraft(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, 'reconcile_draft', fn(int $sid, array $p) => $this->focusService->reconcileSavedSessionDraft($sid, $p));
    }

    /**
     * GET /dashboard/refocus/focus-blocks
     * Server-rendered navy-and-gold REFOCUS Focus Blocks v1 page (zero mutations on load).
     */
    public function showFocusBlocksWeb(): void
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess(null, false);
        if ($errResponse !== null) {
            $statusCode = $errResponse->get_status();
            $errData = (array) $errResponse->get_data();

            if ($statusCode === 401) {
                wp_safe_redirect(wp_login_url(site_url('/dashboard/refocus/focus-blocks')));
                exit;
            }

            if (($errData['error_code'] ?? '') === 'entitlement_required') {
                status_header(403);
                nocache_headers();
                $studentMeta = $this->buildStudentHeaderMeta($targetStudentId ?: get_current_user_id(), $isParentViewer);
                $this->renderTemplate([
                    'status'        => 'restricted',
                    'can_edit'      => false,
                    'error_code'    => 'entitlement_required',
                    'error_message' => (string) ($errData['error'] ?? 'Active REFOCUS entitlement is required.'),
                    'student'       => $studentMeta,
                    'navigation'    => [
                        'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#programs')],
                        'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => false],
                        'groups'            => [],
                        'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#programs')],
                    ],
                    'focus_view'    => null,
                ]);
                return;
            }

            wp_die(
                esc_html((string) ($errData['error'] ?? 'Access denied.')),
                'Unauthorized Access',
                ['response' => $statusCode]
            );
        }

        $studentMeta = $this->buildStudentHeaderMeta($targetStudentId, $isParentViewer);
        $navigation = $this->homeService->buildProgramNavigation($targetStudentId, $isParentViewer, 'focus_blocks');

        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'read');
        try {
            if ($simReadErr !== null) {
                throw new RuntimeException($simReadErr);
            }
            $vm = $this->focusService->getFocusBlocksViewModel(
                $targetStudentId,
                $this->extractViewOptions($_GET, $isParentViewer)
            );
            $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'focus_blocks', false) : [];
            $isTrialExpiredReadonly = (($eval['tier'] ?? '') === 'trial_expired_readonly');

            $envelope = [
                'status'                    => 'ok',
                'can_edit'                  => !$isParentViewer && !$isTrialExpiredReadonly,
                'is_trial_expired_readonly' => $isTrialExpiredReadonly,
                'student'                   => $studentMeta,
                'navigation'                => $navigation,
                'focus_view'                => $vm,
            ];
        } catch (Throwable $e) {
            $envelope = [
                'status'        => 'unavailable',
                'can_edit'      => false,
                'error_code'    => 'focus_read_unavailable',
                'error_message' => 'Focus Blocks is temporarily unavailable. Your recorded study sessions and Daily Missions are untouched.',
                'student'       => $studentMeta,
                'navigation'    => $navigation,
                'focus_view'    => null,
            ];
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
     * @param array<string, mixed> $focusEnvelope
     */
    protected function renderTemplate(array $focusEnvelope): void
    {
        $templateData = [
            'focus_envelope'            => $focusEnvelope,
            'is_trial_expired_readonly' => !empty($focusEnvelope['is_trial_expired_readonly']),
            'can_edit'                  => !empty($focusEnvelope['can_edit']),
            'rest_base_url'             => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/focus-blocks')),
            'daily_missions_api_url'    => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/daily-missions')),
            'rest_nonce'                => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/focus-blocks-page', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/focus-blocks-page.php';
        if (file_exists($file)) {
            $focus_envelope = $templateData['focus_envelope'];
            $rest_base_url = $templateData['rest_base_url'];
            $daily_missions_api_url = $templateData['daily_missions_api_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }
}
