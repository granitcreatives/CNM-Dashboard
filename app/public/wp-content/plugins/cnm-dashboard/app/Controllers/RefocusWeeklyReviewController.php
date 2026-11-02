<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\App\Services\Refocus\WeeklyReviewService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Exceptions\WeeklyReviewConflictException;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Weekly Review & Mentorship v1.
 *
 * Enforces:
 * - Server-side authentication (401), strict student ownership (403/404),
 *   verified parent read-only summary delegation (stripping private reflections,
 *   blockers, distraction notes, and mentor conversations/feedback), strict write
 *   refusal for parents & foreign students (403), and active `refocus` entitlement (403).
 * - Zero database mutations on GET / page open.
 * - Explicit HTTP 409 conflicts (stale review `expected_version`, stale canonical
 *   planner `expected_planner_revision`, modified draft after ambiguous/partial commit)
 *   with authoritative `workspace` and `refreshed_comparison`.
 * - Distinct HTTP 503 retryable outage responses on database failures (never fabricating
 *   zero tasks, zero study minutes, or empty review history).
 */
class RefocusWeeklyReviewController
{
    protected WeeklyReviewService $reviewService;
    protected RefocusHomeService $homeService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?WeeklyReviewService $reviewService = null,
        ?RefocusHomeService $homeService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->reviewService = $reviewService ?? new WeeklyReviewService();
        $this->homeService = $homeService ?? new RefocusHomeService();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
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

        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'error'      => 'Parent accounts have read-only access and cannot create, modify, or share Weekly Reviews.',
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
                        'error'      => 'Forbidden: you cannot modify another student\'s Weekly Review.',
                    ], 403),
                    $isParentRole,
                    false,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('weekly_review')) {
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
                    'error'      => 'Active REFOCUS program entitlement is required to access Weekly Review.',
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
        $transientKey = 'cnm_test_wr_fail_' . $studentId;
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

        return (string) ($cfg['message'] ?? 'Simulated Weekly Review temporary service interruption.');
    }

    /**
     * @param array<string, mixed> $params
     * @return ?array<string, mixed>
     */
    protected function safeLoadWorkspace(int $studentId, array $params, bool $isParentViewer, bool $isAdmin): ?array
    {
        try {
            return $this->reviewService->getWorkspace($studentId, $params, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/weekly-review
     * Pure read-only Home & Workspace endpoint: zero DB writes.
     */
    public function getWorkspace(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer, $isAdmin] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);
        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'read');
        if ($simReadErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'weekly_review_read_unavailable',
                'error'      => $simReadErr,
            ], 503);
        }

        try {
            $workspace = $this->reviewService->getWorkspace($targetStudentId, $params, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);
            return new WP_REST_Response([
                'status'    => 'ok',
                'workspace' => $workspace,
            ], 200);
        } catch (WeeklyReviewConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : 'error',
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
                'error_code' => 'weekly_review_read_unavailable',
                'error'      => 'Weekly Review data is temporarily unavailable. Your study records, plans, and saved reviews are untouched.',
            ], 503);
        }
    }

    /**
     * Shared guarded mutation executor enforcing auth, fixture failure simulation, 400/403/404/409/503 contracts.
     */
    protected function executeMutation(WP_REST_Request $request, string $operation, callable $mutationFn): WP_REST_Response
    {
        [$targetStudentId, $errResponse, , $isAdmin] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);

        $simPreErr = $this->consumeFixtureFailureIfArmed($targetStudentId, $operation);
        if ($simPreErr !== null) {
            return new WP_REST_Response([
                'status'     => 'unavailable',
                'retryable'  => true,
                'error_code' => 'weekly_review_service_unavailable',
                'error'      => $simPreErr,
            ], 503);
        }

        try {
            $result = $mutationFn($targetStudentId, $params, $isAdmin);

            $simPostCommitErr = $this->consumeFixtureFailureIfArmed($targetStudentId, $operation . '_post_commit');
            if ($simPostCommitErr !== null) {
                return new WP_REST_Response([
                    'status'     => 'unavailable',
                    'retryable'  => true,
                    'error_code' => 'weekly_review_lost_response_after_commit',
                    'error'      => $simPostCommitErr,
                ], 503);
            }

            return new WP_REST_Response(array_merge(['status' => 'ok'], $result), 200);
        } catch (WeeklyReviewConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            $ctx = $ce->getContextData();
            if ($httpCode === 409 && !isset($ctx['workspace'])) {
                $ctx['workspace'] = $this->safeLoadWorkspace($targetStudentId, $params, false, $isAdmin);
            }
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : 'error',
                'error_code' => $ce->getErrorCode(),
                'error'      => $ce->getMessage(),
            ], $ctx), $httpCode);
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
                'error_code' => 'weekly_review_service_unavailable',
                'error'      => 'Could not save your Weekly Review changes right now. Your inputs are preserved — please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/reflect
     */
    public function saveReflection(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'save_reflection',
            fn(int $sid, array $p) => $this->reviewService->saveReflection($sid, $p)
        );
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/proposals-draft
     */
    public function saveProposalsDraft(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'save_proposals_draft',
            fn(int $sid, array $p) => $this->reviewService->saveProposalsDraft($sid, $p)
        );
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/apply
     */
    public function applyAdjustments(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'apply_adjustments',
            fn(int $sid, array $p, bool $adm = false) => $this->reviewService->applyAdjustmentsAndComplete($sid, $p, $adm)
        );
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/amend
     */
    public function amendReview(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'amend_review',
            fn(int $sid, array $p) => $this->reviewService->amendCompletedReview($sid, $p)
        );
    }

    /**
     * GET|POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/share-preview
     * Builds the exact server-side shareable snapshot preview and hash without mutating state.
     */
    public function previewShareWithMentor(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $params = $this->extractParams($request);
        try {
            $preview = $this->reviewService->getSharePreview($targetStudentId, $params);
            return new WP_REST_Response([
                'status'        => 'ok',
                'share_preview' => $preview,
            ], 200);
        } catch (WeeklyReviewConflictException $ce) {
            $httpCode = $ce->getHttpStatus();
            return new WP_REST_Response(array_merge([
                'status'     => $httpCode === 409 ? 'conflict' : 'error',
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
                'error_code' => 'weekly_review_service_unavailable',
                'error'      => 'Could not build share preview right now. Please retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/share
     */
    public function shareWithMentor(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'share_mentor',
            fn(int $sid, array $p) => $this->reviewService->shareWithMentor($sid, $p)
        );
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/mentor-proposal-action
     */
    public function respondToMentorProposal(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'mentor_proposal_action',
            fn(int $sid, array $p, bool $adm = false) => $this->reviewService->respondToMentorProposal($sid, $p, $adm)
        );
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/weekly-review/discussion
     */
    public function postStudentDiscussion(WP_REST_Request $request): WP_REST_Response
    {
        return $this->executeMutation(
            $request,
            'student_discussion',
            fn(int $sid, array $p) => $this->reviewService->postStudentDiscussion($sid, $p)
        );
    }

    /**
     * GET /dashboard/refocus/weekly-review
     * Server-rendered navy-and-gold REFOCUS Weekly Review & Mentorship v1 page (zero DB writes on load).
     */
    public function showWeeklyReviewWeb(): void
    {
        [$targetStudentId, $errResponse, $isParentViewer, $isAdmin] = $this->authorizeAccess(null, false);
        if ($errResponse !== null) {
            $statusCode = $errResponse->get_status();
            $errData = (array) $errResponse->get_data();

            if ($statusCode === 401) {
                $returnUrl = site_url('/dashboard/refocus/weekly-review');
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
                    'error_message' => (string) ($errData['error'] ?? 'Active REFOCUS entitlement is required.'),
                    'student'       => $studentMeta,
                    'navigation'    => [
                        'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#programs')],
                        'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => false],
                        'groups'            => [],
                        'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#programs')],
                    ],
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
        $navigation = $this->homeService->buildProgramNavigation($targetStudentId, $isParentViewer, 'weekly_review');

        $httpStatus = 200;
        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'read');

        try {
            if ($simReadErr !== null) {
                throw new RuntimeException($simReadErr);
            }

            $workspace = $this->reviewService->getWorkspace($targetStudentId, $_GET, [
                'is_parent_viewer' => $isParentViewer,
                'is_admin'         => $isAdmin,
            ]);

            $envelope = [
                'status'     => 'ok',
                'can_edit'   => !$isParentViewer,
                'student'    => $studentMeta,
                'navigation' => $navigation,
                'workspace'  => $workspace,
            ];
        } catch (Throwable $e) {
            $httpStatus = 503;
            $envelope = [
                'status'        => 'unavailable',
                'can_edit'      => false,
                'error_code'    => 'weekly_review_read_unavailable',
                'error_message' => 'Weekly Review is temporarily unavailable. Your study records, plans, and saved reviews are untouched.',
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
     * @param array<string, mixed> $reviewEnvelope
     */
    protected function renderTemplate(array $reviewEnvelope): void
    {
        $templateData = [
            'review_envelope' => $reviewEnvelope,
            'rest_base_url'   => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/weekly-review')),
            'rest_nonce'      => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/weekly-review-page', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/weekly-review-page.php';
        if (file_exists($file)) {
            $review_envelope = $templateData['review_envelope'];
            $rest_base_url = $templateData['rest_base_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }
}
