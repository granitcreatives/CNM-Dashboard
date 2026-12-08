<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\StrategySessionsService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Exceptions\StrategySessionsConflictException;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Strategy Sessions v1.
 *
 * Enforces:
 * - Server-side authentication (401), strict student ownership (403/404),
 *   verified parent read-only summary delegation (excluding private exercise drafts,
 *   chosen action text, reflections, and follow-up notes), strict write refusal
 *   for parents & foreign students (403), mentor access refusal (mentors do not
 *   gain access merely because assigned to a student), and active `refocus` entitlement (403).
 * - Zero database mutations on GET / page open.
 * - Explicit HTTP 409 conflicts (`action_payload_conflict`, `stale_application_version`,
 *   `stale_planner_revision`, `linked_task_modified_externally`, `linked_task_unavailable`)
 *   with authoritative state and `refreshed_comparison`.
 * - Distinct HTTP 503 retryable outage responses on database failures.
 */
class RefocusStrategySessionsController
{
    protected StrategySessionsService $strategyService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?StrategySessionsService $strategyService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->strategyService = $strategyService ?? (
            function_exists('cnm_app')
                ? (cnm_app(StrategySessionsService::class) ?: new StrategySessionsService())
                : new StrategySessionsService()
        );
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
     * Authorize access for Strategy Sessions web and REST requests.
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
                    'error'      => 'Authentication required.',
                ], 401),
                false,
                false,
            ];
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth !== null && $this->auth->hasRole('administrator'));
        $isParentRole = in_array('parent', $roles, true);
        $isMentorRole = in_array('mentor', $roles, true)
            || in_array('cnm_mentor', $roles, true)
            || in_array('faculty', $roles, true);
        $isStudentRole = in_array('student', $roles, true);

        // Mentors do not gain access to Strategy Sessions merely because assigned to a student (Section 10)
        if ($isMentorRole && !$isAdmin && !$isStudentRole) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'mentor_access_forbidden',
                    'error'      => 'Access denied: Strategy Sessions exercises, trials, and follow-ups are private to the student.',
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
                    'error'      => 'Parent accounts have read-only access and cannot modify Strategy Sessions exercises or follow-ups.',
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
                    false,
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
                        'error'      => 'Forbidden: you cannot modify another student\'s Strategy Sessions workspace.',
                    ], 403),
                    $isParentRole,
                    false,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('strategy_sessions')) {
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
                    false,
                ];
            }
            $isParentViewer = true;
        } elseif (!$isAdmin && $isSelf) {
            $isStudent = $isStudentRole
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
                    false,
                ];
            }
        }

        $hasRefocusAccess = $isAdmin
            || ($this->auth !== null
                ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')
                : false);

        if (!$hasRefocusAccess) {
            return [
                $targetStudentId,
                new WP_REST_Response([
                    'status'     => 'restricted',
                    'error_code' => 'entitlement_required',
                    'error'      => 'Active REFOCUS program entitlement is required to access Strategy Sessions.',
                ], 403),
                $isParentViewer,
                $isAdmin,
            ];
        }

        return [$targetStudentId, null, $isParentViewer, $isAdmin];
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $jsonParams = $request->get_json_params();
        $bodyParams = $request->get_body_params();
        $queryParams = $request->get_query_params();
        $urlParams = $request->get_url_params();
        return array_merge(
            is_array($urlParams) ? $urlParams : [],
            is_array($queryParams) ? $queryParams : [],
            is_array($bodyParams) ? $bodyParams : [],
            is_array($jsonParams) ? $jsonParams : []
        );
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/strategy-sessions
     * Pure read-only Strategy Sessions home & methods endpoint.
     */
    public function getWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer, $isAdmin] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);

        try {
            $workspace = $this->strategyService->getWorkspace($targetStudentId, $params, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);
            return new WP_REST_Response([
                'status'    => 'ok',
                'workspace' => $workspace,
            ], 200);
        } catch (StrategySessionsConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : ($httpCode === 503 ? 'unavailable' : 'error'),
                'retryable'  => ($httpCode === 503),
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
            ], $ce->getContextData()), $httpCode);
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
                'error_code' => 'strategy_sessions_read_unavailable',
                'error'      => 'Strategy Sessions data is temporarily unavailable. Your study records, plans, and saved exercises are untouched.',
            ], 503);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/session/(?P<session_id>\d+)
     * Pure read-only individual Session Workspace endpoint.
     */
    public function getSessionWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer, $isAdmin] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);

        try {
            $sessionWorkspace = $this->strategyService->getSessionWorkspaceData($targetStudentId, $params, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);
            return new WP_REST_Response([
                'status'            => 'ok',
                'session_workspace' => $sessionWorkspace,
            ], 200);
        } catch (StrategySessionsConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : ($httpCode === 503 ? 'unavailable' : 'error'),
                'retryable'  => ($httpCode === 503),
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
            ], $ce->getContextData()), $httpCode);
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
                'error_code' => 'strategy_session_read_unavailable',
                'error'      => 'Session workspace is temporarily unavailable. Your saved exercise and study records are untouched.',
            ], 503);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/session/(?P<session_id>\d+)/captions.vtt
     * Authenticated WebVTT caption track endpoint for HTML5 `<track kind="captions">`.
     */
    public function streamCaptionsVtt(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);
        $sessionId = (int) ($params['session_id'] ?? ($request->get_param('session_id') ?? 0));

        try {
            $vttContent = $this->strategyService->getSessionCaptionsVtt($targetStudentId, $sessionId);
            if (php_sapi_name() === 'cli' && (empty($_GET['raw']) || $_GET['raw'] !== '1')) {
                $response = new WP_REST_Response([
                    'status'       => 'ok',
                    'session_id'   => $sessionId,
                    'content_type' => 'text/vtt; charset=utf-8',
                    'vtt'          => $vttContent,
                ], 200);
                $response->header('Content-Type', 'text/vtt; charset=utf-8');
                $response->header('Cache-Control', 'private, no-store, must-revalidate');
                return $response;
            }

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(200);
            header('Content-Type: text/vtt; charset=utf-8');
            header('Cache-Control: private, no-store, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            echo $vttContent;
            exit;
        } catch (StrategySessionsConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
            ], $httpCode);
        } catch (InvalidArgumentException $ie) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $ie->getMessage(),
            ], 400);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/author
     * Author or update a Strategy Session spec (Administrator / Founder authoring endpoint).
     */
    public function authorSession(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'authentication_required',
                'error'      => 'Authentication required.',
            ], 401);
        }

        $isAdmin = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth !== null && $this->auth->hasRole('administrator'));
        if (!$isAdmin) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'authoring_forbidden',
                'error'      => 'Only administrators or curriculum authors can publish or update Strategy Sessions.',
            ], 403);
        }

        $params = $this->extractParams($request);
        try {
            $authored = $this->strategyService->upsertStrategySession($params, $currentUserId);
            return new WP_REST_Response([
                'status'  => 'ok',
                'session' => $authored,
            ], 200);
        } catch (InvalidArgumentException $ie) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $ie->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, [
                'status'     => 'error',
                'error_code' => 'authoring_failed',
                'error'      => 'Failed to save strategy session due to a server error.',
            ]);
        }
    }

    /**
     * Shared guarded mutation executor enforcing auth, 400/403/404/409/422/503 contracts.
     */
    protected function executeMutation(WP_REST_Request $request, callable $mutationFn): WP_REST_Response
    {
        [$targetStudentId, $errResponse, , $isAdmin] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);

        try {
            $result = $mutationFn($targetStudentId, $params, $isAdmin);
            return new WP_REST_Response(array_merge([
                'status' => 'ok',
            ], $result), 200);
        } catch (StrategySessionsConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : ($httpCode === 503 ? 'unavailable' : 'error'),
                'retryable'  => ($httpCode === 503),
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
            ], $ce->getContextData()), $httpCode);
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
                'error_code' => 'strategy_sessions_service_unavailable',
                'error'      => 'Could not save right now. Your input is preserved locally so you can retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/playback
     */
    public function recordPlayback(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            return [
                'playback' => $this->strategyService->recordPlayback($studentId, $params),
            ];
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/bookmark
     */
    public function saveBookmark(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            return $this->strategyService->saveBookmark($studentId, $params);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/doubt
     */
    public function submitDoubt(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            return $this->strategyService->submitDoubt($studentId, $params);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/exercise/save
     */
    public function saveExercise(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            $res = $this->strategyService->saveExercise($studentId, $params);
            return array_merge($res, [
                'workspace' => $this->strategyService->getWorkspace($studentId, [
                    'session_id'      => $params['session_id'] ?? null,
                    'application_uid' => $res['application']['application_uid'] ?? null,
                ]),
            ]);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/exercise/preview-task-change
     */
    public function previewTaskChange(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            return $this->strategyService->previewTaskChange($studentId, $params);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/exercise/apply-task-change
     */
    public function applyTaskChange(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            $res = $this->strategyService->applyTaskChange($studentId, $params);
            return array_merge($res, [
                'workspace' => $this->strategyService->getWorkspace($studentId, [
                    'session_id'      => $res['application']['session_id'] ?? ($params['session_id'] ?? null),
                    'application_uid' => $res['application']['application_uid'] ?? null,
                ]),
            ]);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/application/mark-tried
     */
    public function markMethodTried(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            $res = $this->strategyService->markMethodTried($studentId, $params);
            return array_merge($res, [
                'workspace' => $this->strategyService->getWorkspace($studentId, [
                    'tab'             => 'methods',
                    'application_uid' => $res['application']['application_uid'] ?? null,
                ]),
            ]);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/application/follow-up
     */
    public function saveFollowUp(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            $res = $this->strategyService->saveFollowUp($studentId, $params);
            return array_merge($res, [
                'workspace' => $this->strategyService->getWorkspace($studentId, [
                    'tab'             => 'methods',
                    'subtab'          => 'history',
                    'application_uid' => $res['application']['application_uid'] ?? null,
                ]),
            ]);
        });
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/strategy-sessions/application/stop
     */
    public function stopApplication(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation($request, function (int $studentId, array $params): array {
            $res = $this->strategyService->stopApplication($studentId, $params);
            return array_merge($res, [
                'workspace' => $this->strategyService->getWorkspace($studentId, [
                    'tab'             => 'methods',
                    'subtab'          => 'history',
                    'application_uid' => $res['application']['application_uid'] ?? null,
                ]),
            ]);
        });
    }

    /**
     * Web route handler for:
     * - GET /dashboard/refocus/strategy-sessions
     * - GET /dashboard/refocus/strategy-sessions/{session_id}
     *
     * @param array<string, mixed> $routeParams
     */
    public function showStrategySessionsWeb(array $routeParams = []): void
    {
        [$targetStudentId, $errResponse, $isParentViewer, $isAdmin] = $this->authorizeAccess(null, false);
        if ($errResponse !== null) {
            $statusCode = $errResponse->get_status();
            $errData = (array) $errResponse->get_data();

            if ($statusCode === 401) {
                $returnUrl = site_url('/dashboard/refocus/strategy-sessions');
                if (!empty($routeParams['session_id'])) {
                    $returnUrl = site_url('/dashboard/refocus/strategy-sessions/' . (int) $routeParams['session_id']);
                }
                if (!empty($_SERVER['QUERY_STRING'])) {
                    $returnUrl .= '?' . sanitize_text_field(wp_unslash((string) $_SERVER['QUERY_STRING']));
                }
                wp_safe_redirect(wp_login_url($returnUrl));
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
                    'error_message' => (string) ($errData['error'] ?? 'Active REFOCUS program entitlement is required.'),
                    'student'       => $studentMeta,
                    'navigation'    => $this->strategyService->buildNavigation($targetStudentId ?: get_current_user_id(), $isParentViewer),
                    'workspace'     => null,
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
        $navigation = $this->strategyService->buildNavigation($targetStudentId, $isParentViewer);

        $queryParams = is_array($_GET) ? $_GET : [];
        if (!empty($routeParams['session_id'])) {
            $queryParams['session_id'] = (int) $routeParams['session_id'];
        }

        $httpStatus = 200;
        try {
            $workspace = $this->strategyService->getWorkspace($targetStudentId, $queryParams, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);

            if (!empty($workspace['session_error']['http_status'])) {
                $httpStatus = (int) $workspace['session_error']['http_status'];
            }

            $envelope = [
                'status'     => 'ok',
                'can_edit'   => !$isParentViewer,
                'student'    => $studentMeta,
                'navigation' => $navigation,
                'workspace'  => $workspace,
            ];
        } catch (StrategySessionsConflictException $ce) {
            $httpStatus = $ce->getHttpStatus();
            $envelope = [
                'status'        => $httpStatus === 503 ? 'unavailable' : 'error',
                'can_edit'      => false,
                'error_code'    => $ce->getErrorCode(),
                'error_message' => $ce->getMessage(),
                'student'       => $studentMeta,
                'navigation'    => $navigation,
                'workspace'     => null,
            ];
        } catch (Throwable $e) {
            $httpStatus = 503;
            $envelope = [
                'status'        => 'unavailable',
                'can_edit'      => false,
                'error_code'    => 'strategy_sessions_read_unavailable',
                'error_message' => 'Strategy Sessions is temporarily unavailable. Your study records, plans, and saved exercises are untouched.',
                'student'       => $studentMeta,
                'navigation'    => $navigation,
                'workspace'     => null,
            ];
        }

        status_header($httpStatus);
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
     * @param array<string, mixed> $strategyEnvelope
     */
    protected function renderTemplate(array $strategyEnvelope): void
    {
        $templateData = [
            'strategy_envelope' => $strategyEnvelope,
            'rest_base_url'     => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/strategy-sessions')),
            'rest_nonce'        => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/strategy-sessions-page', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/strategy-sessions-page.php';
        if (file_exists($file)) {
            $strategy_envelope = $templateData['strategy_envelope'];
            $rest_base_url = $templateData['rest_base_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }
}
