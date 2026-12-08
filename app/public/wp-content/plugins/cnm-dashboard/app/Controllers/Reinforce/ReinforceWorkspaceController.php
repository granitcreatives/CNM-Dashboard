<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reinforce;

use CNM\Dashboard\Services\Reinforce\ReinforceWorkspaceService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * REINFORCE Workspace Controller
 *
 * Handles Web and REST endpoints for the REINFORCE Problem-Solving & DPP Workspace:
 * - GET  /dashboard/reinforce/workspace/{id}
 * - GET  /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}
 * - POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/hint
 * - POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/solution
 * - POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/answer
 * - POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/submit
 */
class ReinforceWorkspaceController {
    protected ReinforceWorkspaceService $workspaceService;
    protected ?AuthorizationService $auth;
    protected ?View $view;
    protected ?EntitlementRepository $entRepo;

    public function __construct(
        ?ReinforceWorkspaceService $workspaceService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null,
        ?EntitlementRepository $entRepo = null
    ) {
        $this->workspaceService = $workspaceService ?? (function_exists('cnm_app') ? cnm_app(ReinforceWorkspaceService::class) : new ReinforceWorkspaceService());
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
        $this->entRepo = $entRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    /**
     * Resolve and authorize the caller and target student.
     * Enforces:
     * - 401 for unauthenticated.
     * - 403 parent_write_forbidden for parent accounts attempting write actions.
     * - 403 forbidden for cross-student access.
     * - 403 reinforce_entitlement_required for unentitled student.
     *
     * @param WP_REST_Request|null $request
     * @param bool $requireWrite
     * @param bool $isWeb
     * @return array{0:int, 1:?WP_REST_Response, 2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeAccess(?WP_REST_Request $request = null, bool $requireWrite = false, bool $isWeb = false, ?string $subtoolOverride = null): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'authentication_required',
                    'message'    => 'Login required.',
                ], 401),
                false,
            ];
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        $isParentRole = \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);

        // Strict parent write protection
        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'message'    => 'Parent accounts have read-only access.',
                ], 403),
                true,
            ];
        }

        $requestedStudentId = 0;
        if ($request !== null) {
            $requestedStudentId = (int) ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0);
        } else {
            if (isset($_GET['target_student_id'])) {
                $requestedStudentId = (int) $_GET['target_student_id'];
            } elseif (isset($_GET['student_id'])) {
                $requestedStudentId = (int) $_GET['student_id'];
            }
        }

        if ($requestedStudentId <= 0 && $isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $requestedStudentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if ($requestedStudentId <= 0 && $isParentRole && !$isAdmin) {
            $mappedIds = \CNM\Dashboard\Services\Auth\AuthorizationService::fetchLinkedStudentIdsForParent($currentUserId);
            if (count($mappedIds) === 1) {
                $requestedStudentId = (int) $mappedIds[0];
            } else {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'message'    => 'Valid linked student required.',
                    ], 403),
                    true,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf = ($targetStudentId === $currentUserId);
        $isParentViewer = false;

        // Student role validation for self-access
        if (!$isAdmin && $isSelf) {
            if (!in_array('student', $roles, true)) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden',
                        'message'    => 'Student role required.',
                    ], 403),
                    false,
                ];
            }
        }

        // Cross-account access validation
        if (!$isAdmin && !$isSelf) {
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden',
                        'message'    => 'Not authorised to modify another student\'s practice.',
                    ], 403),
                    false,
                ];
            }
            if ($isParentRole) {
                if (\CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($currentUserId, $targetStudentId)) {
                    $isParentViewer = true;
                } else {
                    return [
                        0,
                        new WP_REST_Response([
                            'status'     => 'error',
                            'error_code' => 'access_denied',
                            'message'    => 'Not authorised to view this student.',
                        ], 403),
                        false,
                    ];
                }
            } else {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden',
                        'message'    => 'Cross-student access forbidden.',
                    ], 403),
                    false,
                ];
            }
        }

        // Entitlement check
        if (!$isAdmin && !$this->workspaceService->hasEntitlement($targetStudentId)) {
            $evalKey = $subtoolOverride;
            if ($evalKey === null && static::class === self::class) {
                // Only ReinforceWorkspaceController itself handles the starter practice set
                $lessonId = 0;
                if ($request !== null) {
                    $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
                } elseif ($isWeb) {
                    $lessonId = (int) (isset($_GET['lesson_id']) ? $_GET['lesson_id'] : (isset($_GET['id']) ? $_GET['id'] : 1));
                }
                if ($lessonId > 0 && class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class) && \CNM\Dashboard\Services\Commerce\StudentTrialService::isStarterReinforceSet($lessonId)) {
                    $evalKey = 'reinforce_starter';
                }
            }

            if ($evalKey !== null) {
                $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                    ? cnm_evaluate_subtool_access($targetStudentId, 'reinforce', $evalKey, $requireWrite)
                    : ['allowed' => false];
                if (!empty($subtoolAccess['allowed'])) {
                    return [$targetStudentId, null, $isParentViewer];
                }
                if (($subtoolAccess['error_code'] ?? '') === 'trial_expired_upgrade_required') {
                    if ($isWeb) {
                        return [$targetStudentId, null, $isParentViewer];
                    }
                    return [
                        0,
                        new WP_REST_Response([
                            'status'     => 'error',
                            'error_code' => 'trial_expired_upgrade_required',
                            'message'    => 'Your 7-day free trial has expired. Upgrade to CNM Pro to make changes.',
                        ], 403),
                        false,
                    ];
                }
            }

            if ($isWeb) {
                // For web view, permit rendering the honest unentitled state card in workspace template
                return [$targetStudentId, null, $isParentViewer];
            }
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'reinforce_entitlement_required',
                    'message'    => 'Active REINFORCE entitlement required.',
                ], 403),
                false,
            ];
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * Resolve return_to context into [returnKey, returnLabel, returnUrl].
     *
     * @param string $returnTo
     * @return array{0:string, 1:string, 2:string}
     */
    public function resolveReturnContext(string $returnTo): array {
        return $this->workspaceService->resolveReturnContext($returnTo);
    }

    /**
     * Web page: GET /dashboard/reinforce/workspace/{id}
     *
     * @param mixed $request Array of route params, or WP_REST_Request
     * @return void
     */
    public function showWorkspaceWeb($request = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            $uri = $_SERVER['REQUEST_URI'] ?? '/dashboard/reinforce';
            wp_safe_redirect(site_url('/login?redirect_to=' . urlencode($uri)));
            exit;
        }

        $lessonId = 0;
        if ($request instanceof WP_REST_Request) {
            $lessonId = (int) $request->get_param('id');
        } elseif (is_array($request) && !empty($request['id'])) {
            $lessonId = (int) $request['id'];
        }
        if ($lessonId <= 0 && isset($_GET['id'])) {
            $lessonId = (int) $_GET['id'];
        } elseif ($lessonId <= 0 && isset($_GET['lesson_id'])) {
            $lessonId = (int) $_GET['lesson_id'];
        }

        if ($lessonId <= 0) {
            wp_die('A valid practice lesson ID is required.', 'Lesson Not Found', ['response' => 404]);
            exit;
        }

        $evalKey = (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class) && \CNM\Dashboard\Services\Commerce\StudentTrialService::isStarterReinforceSet($lessonId)) ? 'reinforce_starter' : null;
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false, true, $evalKey);
        if ($err !== null) {
            wp_die(esc_html($err->get_data()['message'] ?? 'Access denied.'), 'Access Denied', ['response' => $err->get_status()]);
            exit;
        }

        $rawReturn = (string) ($_GET['return_to'] ?? '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->workspaceService->getWorkspaceData($lessonId, $targetStudentId, $returnKey, $isParentViewer);
        } catch (Throwable $e) {
            error_log('[REINFORCE Workspace Web Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            wp_die(esc_html($e->getMessage()), 'Workspace Error', ['response' => $code]);
            exit;
        }

        $eval = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($targetStudentId, 'reinforce', 'reinforce_starter', false) : [];
        $isTrialExpiredReadonly = (($eval['tier'] ?? '') === 'trial_expired_readonly');

        $viewData = array_merge($payload, [
            'title'                     => ($payload['lesson']['title'] ?? 'Problem Workspace') . ' · REINFORCE Practice',
            'breadcrumb'                => 'Workspace / REINFORCE / Problem Solving',
            'context'                   => 'reinforce',
            'active_target'             => 'reinforce_workspace',
            'studentId'                 => $targetStudentId,
            'lessonId'                  => $lessonId,
            'is_trial_expired_readonly' => $isTrialExpiredReadonly,
            'can_edit'                  => $isTrialExpiredReadonly ? false : ($payload['can_edit'] ?? true),
            'return_to'                 => $returnKey,
            'return_to_label'           => $returnLabel,
            'return_to_url'   => $returnUrl,
        ]);

        if ($this->view !== null) {
            echo $this->view->render('reinforce/workspace', $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/workspace', $viewData);
        }
    }

    /**
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getWorkspaceData(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_lesson_id',
                'message'    => 'A valid lesson ID is required.',
            ], 400);
        }

        $rawReturn = (string) ($request->get_param('return_to') ?: '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->workspaceService->getWorkspaceData($lessonId, $targetStudentId, $returnKey, $isParentViewer);
            return new WP_REST_Response($payload, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Workspace REST Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'workspace_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/hint
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function revealHint(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        $questionId = (int) ($request->get_param('question_id') ?: 0);
        $actionId = trim((string) ($request->get_param('action_id') ?: ''));

        if ($lessonId <= 0 || $questionId <= 0 || $actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_arguments',
                'message'    => 'Valid lesson ID, question_id, and action_id are required.',
            ], 400);
        }

        try {
            $res = $this->workspaceService->revealHint($lessonId, $targetStudentId, $questionId, $actionId);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Reveal Hint Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'reveal_hint_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/solution
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function revealSolution(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        $questionId = (int) ($request->get_param('question_id') ?: 0);
        $actionId = trim((string) ($request->get_param('action_id') ?: ''));
        $allowAutoRetry = (bool) $request->get_param('allow_auto_retry_on_completed');

        if ($lessonId <= 0 || $questionId <= 0 || $actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_arguments',
                'message'    => 'Valid lesson ID, question_id, and action_id are required.',
            ], 400);
        }

        try {
            $res = $this->workspaceService->revealSolution($lessonId, $targetStudentId, $questionId, $actionId, $allowAutoRetry);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Reveal Solution Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'reveal_solution_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/answer
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function recordAnswer(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        $questionId = (int) ($request->get_param('question_id') ?: 0);
        $choiceId = trim((string) ($request->get_param('choice_id') ?: ''));
        $actionId = trim((string) ($request->get_param('action_id') ?: ''));

        if ($lessonId <= 0 || $questionId <= 0 || $choiceId === '' || $actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_arguments',
                'message'    => 'Valid lesson ID, question_id, choice_id, and action_id are required.',
            ], 400);
        }

        try {
            $res = $this->workspaceService->recordAnswer($lessonId, $targetStudentId, $questionId, $choiceId, $actionId);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Record Answer Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'record_answer_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/submit
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitPracticeSet(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        $actionId = trim((string) ($request->get_param('action_id') ?: ''));
        $answers = (array) ($request->get_param('answers') ?: []);
        $timingByQ = (array) ($request->get_param('timing_by_q') ?: []);

        if ($lessonId <= 0 || $actionId === '') {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_arguments',
                'message'    => 'Valid lesson ID and action_id are required.',
            ], 400);
        }

        try {
            $res = $this->workspaceService->submitPracticeSet($lessonId, $targetStudentId, $actionId, $answers, $timingByQ);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Submit Set Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'submit_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/rough-pad
     */
    public function getRoughPad(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }
        if ($isParentViewer) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'parent_access_forbidden',
                'message'    => 'Rough-work scratchpad is private to the student.',
            ], 403);
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_lesson_id',
                'message'    => 'A valid lesson ID is required.',
            ], 400);
        }

        try {
            $state = $this->workspaceService->getRoughPadState($lessonId, $targetStudentId);
            return new WP_REST_Response(array_merge(['success' => true], $state), 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Rough Pad Read Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'rough_pad_read_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: POST /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/rough-pad
     */
    public function saveRoughPad(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_lesson_id',
                'message'    => 'A valid lesson ID is required.',
            ], 400);
        }

        $strokes = $request->get_param('strokes');
        $strokesArr = is_array($strokes) ? $strokes : [];
        $baseImage = (string) ($request->get_param('base_image') ?: '');

        try {
            $res = $this->workspaceService->saveRoughPadState($lessonId, $targetStudentId, $strokesArr, $baseImage);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Rough Pad Save Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'rough_pad_save_error',
                'message'    => $msg,
            ], $code);
        }
    }

    /**
     * REST endpoint: DELETE /wp-json/cnm-dashboard/v1/reinforce/workspace/{id}/rough-pad
     */
    public function clearRoughPad(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('id') ?: $request->get_param('lesson_id') ?: 0);
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_lesson_id',
                'message'    => 'A valid lesson ID is required.',
            ], 400);
        }

        try {
            $res = $this->workspaceService->clearRoughPadState($lessonId, $targetStudentId);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Rough Pad Clear Error] ' . $e->getMessage());
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            $msg = $code >= 500 ? 'An unexpected server error occurred. Please try again.' : $e->getMessage();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'rough_pad_clear_error',
                'message'    => $msg,
            ], $code);
        }
    }
}
