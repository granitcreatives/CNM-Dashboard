<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\ProgressWinsService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Exceptions\ProgressWinsConflictException;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Progress & Wins v1 (`/dashboard/refocus/progress-wins`).
 *
 * Enforces:
 * - Server-side authentication (401), active `refocus` entitlement (403 `entitlement_required`),
 *   and strict student ownership (403/404) on page loads and every API endpoint (including evidence detail).
 * - Verified parent read-only summary delegation (`is_parent_view = true`, `can_edit = false`,
 *   excluding personal wins, private annotations, reflections, distraction notes, and private strategy/mentor content)
 *   and strict write refusal (`403 parent_write_forbidden`).
 * - Mentor access refusal (`403 mentor_access_forbidden`) — assignment alone never exposes private content.
 * - Zero database mutations on GET / page open.
 * - Explicit HTTP 409 conflicts (`version_conflict`, `action_payload_conflict`) and HTTP 503 retryable outage responses.
 */
class RefocusProgressWinsController
{
    protected ProgressWinsService $progressWinsService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?ProgressWinsService $progressWinsService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->progressWinsService = $progressWinsService ?? (
            function_exists('cnm_app')
                ? (cnm_app(ProgressWinsService::class) ?: new ProgressWinsService())
                : new ProgressWinsService()
        );
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
     * Authorize access for Progress & Wins web and REST requests.
     *
     * @return array{0:int,1:?WP_REST_Response,2:bool,3:bool} [targetStudentId, errorResponse, isParentViewer, isAdmin]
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
                    'code'       => 'authentication_required',
                    'error'      => 'Authentication required.',
                    'message'    => 'Authentication required.',
                ], 401),
                false,
                false,
            ];
        }

        $user          = wp_get_current_user();
        $roles         = $user ? (array) $user->roles : [];
        $isAdmin       = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth !== null && $this->auth->hasRole('administrator'));
        $isParentRole  = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true);
        $isMentorRole  = in_array('mentor', $roles, true)
            || in_array('cnm_mentor', $roles, true)
            || in_array('faculty', $roles, true);
        $isStudentRole = in_array('student', $roles, true);

        // Mentors do not gain access to Progress & Wins merely because assigned to a student (Section 12)
        if ($isMentorRole && !$isAdmin && !$isStudentRole) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'mentor_access_forbidden',
                    'code'       => 'mentor_access_forbidden',
                    'error'      => 'Access denied: Progress & Wins personal wins and annotations are private to the student.',
                    'message'    => 'Access denied: Progress & Wins personal wins and annotations are private to the student.',
                ], 403),
                false,
                false,
            ];
        }

        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'code'       => 'parent_write_forbidden',
                    'error'      => 'Parent accounts have read-only access and cannot modify personal wins, favourites, or private notes.',
                    'message'    => 'Parent accounts have read-only access and cannot modify personal wins, favourites, or private notes.',
                ], 403),
                true,
                false,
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
            $mapTable  = $wpdb->prefix . 'cnm_parent_student_mappings';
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
                        'code'       => 'access_denied',
                        'error'      => 'Access denied: valid linked student required.',
                        'message'    => 'Access denied: valid linked student required.',
                    ], 403),
                    true,
                    false,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf          = ($targetStudentId === $currentUserId);
        $isParentViewer  = false;

        if (!$isAdmin && !$isSelf) {
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'write_forbidden',
                        'code'       => 'write_forbidden',
                        'error'      => 'Forbidden: you cannot modify another student\'s Progress & Wins workspace.',
                        'message'    => 'Forbidden: you cannot modify another student\'s Progress & Wins workspace.',
                    ], 403),
                    $isParentRole,
                    false,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('progress_wins')) {
                if ($this->auth !== null && method_exists($this->auth, 'isParentOf')) {
                    $isVerifiedParent = $this->auth->isParentOf($currentUserId, $targetStudentId);
                } else {
                    global $wpdb;
                    $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                    $mapped = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$mapTable} WHERE parent_id = %d AND student_id = %d",
                        $currentUserId,
                        $targetStudentId
                    ));
                    $isVerifiedParent = ($mapped > 0);
                }
            }

            if (!$isVerifiedParent) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden_student_scope',
                        'code'       => 'forbidden_student_scope',
                        'error'      => 'Access denied: you do not have permission to view this student\'s Progress & Wins workspace.',
                        'message'    => 'Access denied: you do not have permission to view this student\'s Progress & Wins workspace.',
                    ], 403),
                    $isParentRole,
                    false,
                ];
            }
            $isParentViewer = true;
        }

        // Enforce active REFOCUS entitlement for the target student
        if (!$isAdmin) {
            $hasRefocus = false;
            if ($this->auth !== null && method_exists($this->auth, 'hasStudentProductAccess')) {
                $hasRefocus = $this->auth->hasStudentProductAccess($targetStudentId, 'refocus');
            } else {
                $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
                if (method_exists($entRepo, 'hasProductAccess')) {
                    $hasRefocus = $entRepo->hasProductAccess($targetStudentId, 'refocus');
                }
            }
            if (!$hasRefocus) {
                $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                    ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'progress_wins', $isWrite)
                    : ['allowed' => false];
                if (!empty($subtoolAccess['allowed'])) {
                    $hasRefocus = true;
                } else {
                    $errCode = $subtoolAccess['error_code'] ?? 'refocus_entitlement_required';
                    $errMsg = !empty($subtoolAccess['is_read_only'])
                        ? 'Your 7-day free trial has ended. Upgrading to REFOCUS Pro unlocks editing.'
                        : 'Active REFOCUS entitlement is required to access Progress & Wins.';
                    return [
                        $targetStudentId,
                        new WP_REST_Response([
                            'status'     => 'error',
                            'error_code' => $errCode,
                            'code'       => $errCode,
                            'error'      => $errMsg,
                            'message'    => $errMsg,
                        ], 403),
                        $isParentViewer,
                        false,
                    ];
                }
            }
        }

        return [$targetStudentId, null, $isParentViewer, $isAdmin];
    }

    /**
     * Extract request parameters from JSON body, POST body, and query parameters.
     *
     * @return array<string, mixed>
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $all   = $request->get_params();
        $json  = $request->get_json_params();
        $body  = $request->get_body_params();
        $query = $request->get_query_params();

        return array_merge(
            is_array($all) ? $all : [],
            is_array($query) ? $query : [],
            is_array($body) ? $body : [],
            is_array($json) ? $json : []
        );
    }

    /**
     * Web route handler: `GET /dashboard/refocus/progress-wins`
     *
     * @param array<string, mixed>|null $params
     */
    public function showPage(?array $params = []): void
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(site_url('/dashboard/refocus/progress-wins')));
            exit;
        }

        [$studentId, $errResp, $isParentViewer] = $this->authorizeAccess(null, false);
        $restBaseUrl = esc_url_raw(rest_url('cnm-dashboard/v1/refocus/progress-wins'));
        $restNonce   = wp_create_nonce('wp_rest');

        if ($errResp !== null) {
            $errData = $errResp->get_data();
            $status  = (int) $errResp->get_status();
            status_header($status);
            $pw_envelope = [
                'status'         => 'restricted',
                'http_status'    => $status,
                'error_code'     => (string) ($errData['error_code'] ?? 'access_denied'),
                'error_message'  => (string) ($errData['error'] ?? 'Access denied.'),
                'can_edit'       => false,
                'is_parent_view' => $isParentViewer,
                'student'        => [
                    'id'             => $studentId,
                    'display_name'   => 'Student',
                    'initials'       => 'ST',
                    'is_parent_view' => $isParentViewer,
                ],
                'navigation'     => $this->progressWinsService->buildNavigation($studentId, $isParentViewer),
                'workspace'      => null,
            ];
            $this->renderTemplate($pw_envelope, $restBaseUrl, $restNonce);
            return;
        }

        $query = [];
        foreach (['tab', 'range_preset', 'range', 'start_date', 'end_date', 'win_search', 'win_source', 'win_date_from', 'win_date_to', 'favourites_only', 'win_sort', 'win_page', 'history_source', 'history_search', 'history_range_only', 'history_page', 'evidence'] as $qk) {
            if (isset($_GET[$qk])) {
                $query[$qk] = sanitize_text_field(wp_unslash((string) $_GET[$qk]));
            }
        }

        try {
            $vm = $this->progressWinsService->getWorkspaceViewModel($studentId, $query, $isParentViewer);
            if (($vm['status'] ?? 'ok') === 'unavailable') {
                status_header(503);
            }
            $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($studentId, 'refocus', 'progress_wins', false) : [];
            $isTrialExpiredReadonly = (($eval['tier'] ?? '') === 'trial_expired_readonly');

            $pw_envelope = [
                'status'                    => (string) ($vm['status'] ?? 'ok'),
                'can_edit'                  => !$isParentViewer && !$isTrialExpiredReadonly,
                'is_trial_expired_readonly' => $isTrialExpiredReadonly,
                'is_parent_view'            => $isParentViewer,
                'student'                   => $vm['student'],
                'navigation'                => $vm['navigation'],
                'workspace'                 => $vm,
            ];
        } catch (InvalidArgumentException $e) {
            // Fallback to default This week if query params had invalid dates on page load
            $vm = $this->progressWinsService->getWorkspaceViewModel($studentId, [], $isParentViewer);
            $vm['initial_validation_error'] = $e->getMessage();
            $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($studentId, 'refocus', 'progress_wins', false) : [];
            $isTrialExpiredReadonly = (($eval['tier'] ?? '') === 'trial_expired_readonly');

            $pw_envelope = [
                'status'                    => 'ok',
                'can_edit'                  => !$isParentViewer && !$isTrialExpiredReadonly,
                'is_trial_expired_readonly' => $isTrialExpiredReadonly,
                'is_parent_view'            => $isParentViewer,
                'student'                   => $vm['student'],
                'navigation'                => $vm['navigation'],
                'workspace'                 => $vm,
            ];
        } catch (Throwable $e) {
            status_header(503);
            $pw_envelope = [
                'status'         => 'unavailable',
                'http_status'    => 503,
                'error_code'     => 'service_unavailable',
                'error_message'  => 'Progress & Wins is temporarily unavailable. Your saved records and achievements are untouched.',
                'can_edit'       => !$isParentViewer,
                'is_parent_view' => $isParentViewer,
                'student'        => [
                    'id'             => $studentId,
                    'display_name'   => 'Student',
                    'initials'       => 'ST',
                    'is_parent_view' => $isParentViewer,
                ],
                'navigation'     => $this->progressWinsService->buildNavigation($studentId, $isParentViewer),
                'workspace'      => null,
            ];
        }

        $this->renderTemplate($pw_envelope, $restBaseUrl, $restNonce);
    }

    /**
     * Render `templates/dashboard/refocus/progress-wins-page.php`.
     *
     * @param array<string, mixed> $pw_envelope
     */
    protected function renderTemplate(array $pw_envelope, string $rest_base_url, string $rest_nonce): void
    {
        $is_trial_expired_readonly = !empty($pw_envelope['is_trial_expired_readonly']);
        $can_edit = !empty($pw_envelope['can_edit']);
        $templateFile = dirname(__DIR__, 2) . '/templates/dashboard/refocus/progress-wins-page.php';
        if (is_file($templateFile)) {
            include $templateFile;
            return;
        }
        echo '<!DOCTYPE html><html><body><p>Progress &amp; Wins template missing.</p></body></html>';
    }

    /**
     * Web endpoint for re-authentication / nonce-refresh handoff (`GET /dashboard/refocus/progress-wins/auth-session`).
     *
     * Evaluates live WordPress cookie session on template_redirect without requiring an active REST nonce.
     * Returns authenticated user ID and fresh REST nonce to support in-flight recovery after re-login.
     *
     * @param array<string, mixed>|null $params
     */
    /**
     * Authenticated session check & nonce refresh web endpoint (`/dashboard/refocus/progress-wins/auth-session`).
     *
     * Directly evaluates the active WordPress auth cookie session without requiring a valid REST nonce,
     * allowing the browser to refresh its restNonce after session expiration or cross-tab login
     * while preserving the pending in-memory action ID and mutation payload.
     *
     * @return array{status:string,authenticated:bool,user_id:int,nonce:string}
     */
    public function checkAuthSession(?array $params = [], bool $doExit = true): array
    {
        $currentUserId = get_current_user_id();
        $isLoggedIn    = ($currentUserId > 0);
        $nonce         = $isLoggedIn ? wp_create_nonce('wp_rest') : '';

        $data = [
            'status'        => 'ok',
            'authenticated' => $isLoggedIn,
            'user_id'       => $currentUserId,
            'nonce'         => $nonce,
        ];

        if ($doExit) {
            status_header(200);
            header('Content-Type: application/json; charset=utf-8');
            echo wp_json_encode($data);
            exit;
        }

        return $data;
    }

    /**
     * REST `GET /cnm-dashboard/v1/refocus/progress-wins` (strictly read-only, zero DB writes).
     */
    public function getWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $vm = $this->progressWinsService->getWorkspaceViewModel($studentId, $params, $isParentViewer);
            $httpCode = ($vm['status'] ?? 'ok') === 'unavailable' ? 503 : 200;
            return new WP_REST_Response([
                'status'    => (string) ($vm['status'] ?? 'ok'),
                'workspace' => $vm,
            ], $httpCode);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_parameters',
                'code'       => 'invalid_parameters',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'error_code' => 'service_unavailable',
                'code'       => 'service_unavailable',
                'retryable'  => true,
                'error'      => 'We could not load Progress & Wins right now. Your saved work and achievements are untouched.',
                'message'    => 'We could not load Progress & Wins right now. Your saved work and achievements are untouched.',
            ], 503);
        }
    }

    /**
     * REST `GET /cnm-dashboard/v1/refocus/progress-wins/evidence` (rechecks source entitlement & ownership).
     */
    public function getEvidence(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($errResp !== null) {
            return $errResp;
        }

        $params      = $this->extractParams($request);
        $evidenceKey = trim((string) ($params['evidence_key'] ?? ($params['evidence'] ?? '')));

        try {
            $detail = $this->progressWinsService->getEvidenceDetail($studentId, $evidenceKey, $isParentViewer);
            return new WP_REST_Response([
                'status'   => (string) ($detail['status'] ?? 'ok'),
                'evidence' => $detail,
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'error_code' => 'source_unavailable',
                'code'       => 'source_unavailable',
                'retryable'  => true,
                'error'      => 'Source evidence could not be loaded right now. Please retry.',
                'message'    => 'Source evidence could not be loaded right now. Please retry.',
            ], 503);
        }
    }

    /**
     * Authoritative REST lookup for unresolved action commit status (`GET /cnm-dashboard/v1/refocus/progress-wins/action-status`).
     *
     * Enables client recovery to verify whether an interrupted request was committed to the action ledger
     * before allowing disposal or replacement.
     */
    /**
     * Authoritative REST lookup for unresolved action commit status (`GET /cnm-dashboard/v1/refocus/progress-wins/action-status`).
     *
     * Student-owner-only read endpoint. Enables client recovery to verify whether an interrupted request was committed
     * to the action ledger before allowing disposal or replacement.
     *
     * Denies linked parents (403 parent_access_forbidden) and unrelated students (403 forbidden_student_scope).
     * Strictly read-only: query parameter `cancel=1` causes zero database changes.
     */
    public function getActionStatus(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp, $isParentViewer, $isAdmin] = $this->authorizeAccess($request, false);
        if ($errResp !== null) {
            return $errResp;
        }

        $currentUserId = get_current_user_id();
        $isSelf        = ($studentId === $currentUserId);
        $user          = wp_get_current_user();
        $roles         = $user ? (array) $user->roles : [];
        $isParentRole  = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true);

        // Deny linked parents explicitly: parents do not need access to private operation receipts or recovery state
        if ($isParentViewer || ($isParentRole && !$isAdmin)) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'parent_access_forbidden',
                'code'       => 'parent_access_forbidden',
                'error'      => 'Parents cannot access student recovery receipts or operation status.',
                'message'    => 'Parents cannot access student recovery receipts or operation status.',
            ], 403);
        }

        // Deny unrelated students: cannot inspect another student's action status
        if (!$isAdmin && !$isSelf) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'forbidden_student_scope',
                'code'       => 'forbidden_student_scope',
                'error'      => 'Forbidden: you cannot access another student\'s action status.',
                'message'    => 'Forbidden: you cannot access another student\'s action status.',
            ], 403);
        }

        $params   = $this->extractParams($request);
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'missing_action_id',
                'code'       => 'missing_action_id',
                'error'      => 'Action ID is required.',
                'message'    => 'Action ID is required.',
            ], 400);
        }
        if (strlen($actionId) > 128 || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/', $actionId)) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_action_id',
                'code'       => 'invalid_action_id',
                'error'      => 'A valid action_id (1-128 alphanumeric, underscore, or hyphen chars) is required.',
                'message'    => 'A valid action_id (1-128 alphanumeric, underscore, or hyphen chars) is required.',
            ], 400);
        }

        try {
            // Strictly read-only: cancel=1 is ignored on GET
            $statusInfo = $this->progressWinsService->checkActionStatus($studentId, $actionId, $params);
            return new WP_REST_Response($statusInfo, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'error_code' => 'service_unavailable',
                'code'       => 'service_unavailable',
                'retryable'  => true,
                'error'      => 'Could not check action status right now. Please retry.',
                'message'    => 'Could not check action status right now. Please retry.',
            ], 503);
        }
    }

    /**
     * Authoritative REST cancellation for uncommitted pending action (`POST /cnm-dashboard/v1/refocus/progress-wins/action-cancel`).
     *
     * Student-owner-only write endpoint. Enables client recovery to explicitly cancel an uncommitted in-flight operation
     * and record a durable tombstone, preventing delayed mutation packets from committing subsequently.
     *
     * Enforces write authorization, nonce validation, and denies linked parents (403 parent_write_forbidden)
     * and foreign students (403 forbidden_student_scope).
     */
    public function cancelAction(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp, $isParentViewer, $isAdmin] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $currentUserId = get_current_user_id();
        $isSelf        = ($studentId === $currentUserId);
        $user          = wp_get_current_user();
        $roles         = $user ? (array) $user->roles : [];
        $isParentRole  = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true);

        if ($isParentViewer || ($isParentRole && !$isAdmin)) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'parent_write_forbidden',
                'code'       => 'parent_write_forbidden',
                'error'      => 'Parents cannot cancel student operations.',
                'message'    => 'Parents cannot cancel student operations.',
            ], 403);
        }

        if (!$isAdmin && !$isSelf) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'forbidden_student_scope',
                'code'       => 'forbidden_student_scope',
                'error'      => 'Forbidden: you cannot cancel another student\'s action.',
                'message'    => 'Forbidden: you cannot cancel another student\'s action.',
            ], 403);
        }

        $params   = $this->extractParams($request);
        $actionId = trim((string) ($params['action_id'] ?? ''));
        if ($actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'missing_action_id',
                'code'       => 'missing_action_id',
                'error'      => 'Action ID is required.',
                'message'    => 'Action ID is required.',
            ], 400);
        }
        if (strlen($actionId) > 128 || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/', $actionId)) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_action_id',
                'code'       => 'invalid_action_id',
                'error'      => 'A valid action_id (1-128 alphanumeric, underscore, or hyphen chars) is required.',
                'message'    => 'A valid action_id (1-128 alphanumeric, underscore, or hyphen chars) is required.',
            ], 400);
        }

        try {
            $cancelInfo = $this->progressWinsService->cancelAction($studentId, $actionId, $params);
            return new WP_REST_Response($cancelInfo, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'error_code' => 'service_unavailable',
                'code'       => 'service_unavailable',
                'retryable'  => true,
                'error'      => 'Could not cancel action right now. Please retry.',
                'message'    => 'Could not cancel action right now. Please retry.',
            ], 503);
        }
    }

    /**
     * REST `POST /cnm-dashboard/v1/refocus/progress-wins/personal-win/create`
     */
    public function createPersonalWin(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $res = $this->progressWinsService->createPersonalWin($studentId, $params, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'persistence_failure',
                'code'       => 'persistence_failure',
                'retryable'  => true,
                'error'      => 'We could not save your personal win right now. Your entered text and date are preserved—please retry.',
                'message'    => 'We could not save your personal win right now. Your entered text and date are preserved—please retry.',
            ], 503);
        }
    }

    /**
     * REST `POST /cnm-dashboard/v1/refocus/progress-wins/personal-win/update`
     */
    public function updatePersonalWin(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $res = $this->progressWinsService->updatePersonalWin($studentId, $params, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'persistence_failure',
                'code'       => 'persistence_failure',
                'retryable'  => true,
                'error'      => 'We could not update your personal win right now. Your edits are preserved—please retry.',
                'message'    => 'We could not update your personal win right now. Your edits are preserved—please retry.',
            ], 503);
        }
    }

    /**
     * REST `POST /cnm-dashboard/v1/refocus/progress-wins/personal-win/delete`
     */
    public function deletePersonalWin(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $res = $this->progressWinsService->deletePersonalWin($studentId, $params, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'persistence_failure',
                'code'       => 'persistence_failure',
                'retryable'  => true,
                'error'      => 'We could not delete this personal win right now. Please retry.',
                'message'    => 'We could not delete this personal win right now. Please retry.',
            ], 503);
        }
    }

    /**
     * REST `POST /cnm-dashboard/v1/refocus/progress-wins/favourite`
     */
    public function setFavourite(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $res = $this->progressWinsService->setFavourite($studentId, $params, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'persistence_failure',
                'code'       => 'persistence_failure',
                'retryable'  => true,
                'error'      => 'We could not save your favourite setting right now. Please retry.',
                'message'    => 'We could not save your favourite setting right now. Please retry.',
            ], 503);
        }
    }

    /**
     * REST `POST /cnm-dashboard/v1/refocus/progress-wins/private-note`
     */
    public function savePrivateNote(WP_REST_Request $request): WP_REST_Response
    {
        [$studentId, $errResp] = $this->authorizeAccess($request, true);
        if ($errResp !== null) {
            return $errResp;
        }

        $params = $this->extractParams($request);
        try {
            $res = $this->progressWinsService->savePrivateNote($studentId, $params, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'code'       => 'validation_error',
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], 400);
        } catch (ProgressWinsConflictException $e) {
            return new WP_REST_Response(array_merge([
                'status'     => 'conflict',
                'error_code' => $e->getErrorCode(),
                'code'       => $e->getErrorCode(),
                'error'      => $e->getMessage(),
                'message'    => $e->getMessage(),
            ], $e->getContextData()), $e->getHttpStatus());
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'persistence_failure',
                'code'       => 'persistence_failure',
                'retryable'  => true,
                'error'      => 'We could not save your private note right now. Your entered note is preserved—please retry.',
                'message'    => 'We could not save your private note right now. Your entered note is preserved—please retry.',
            ], 503);
        }
    }
}
