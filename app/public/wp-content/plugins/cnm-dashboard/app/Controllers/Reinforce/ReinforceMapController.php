<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reinforce;

use CNM\Dashboard\Services\Reinforce\ReinforceMapService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * REINFORCE Map Controller
 *
 * Handles Web and REST endpoints for the REINFORCE Topic & Practice Map:
 * - GET /dashboard/reinforce/map
 * - GET /wp-json/cnm-dashboard/v1/reinforce/map
 * - GET /wp-json/cnm-dashboard/v1/reinforce/filters
 * - GET /wp-json/cnm-dashboard/v1/reinforce/sets
 */
class ReinforceMapController {
    protected ReinforceMapService $mapService;
    protected ?AuthorizationService $auth;
    protected ?View $view;
    protected EntitlementRepository $entitlementRepo;

    public function __construct(
        ?ReinforceMapService $mapService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null,
        ?EntitlementRepository $entitlementRepo = null
    ) {
        $this->mapService = $mapService ?? (function_exists('cnm_app') ? cnm_app(ReinforceMapService::class) : new ReinforceMapService());
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    /**
     * Resolve and authorize the caller and target student.
     *
     * @param WP_REST_Request|null $request
     * @param bool $requireWrite
     * @return array{0:int, 1:?WP_REST_Response, 2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeAccess(?WP_REST_Request $request = null, bool $requireWrite = false): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [
                0,
                new WP_REST_Response(['status' => 'error', 'error_code' => 'authentication_required', 'message' => 'Login required.'], 401),
                false,
            ];
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        $isParentRole = in_array('parent', $roles, true);

        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response(['status' => 'error', 'error_code' => 'parent_write_forbidden', 'message' => 'Parent accounts have read-only access.'], 403),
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
                    new WP_REST_Response(['status' => 'error', 'error_code' => 'access_denied', 'message' => 'Valid linked student required.'], 403),
                    true,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf = ($targetStudentId === $currentUserId);
        $isParentViewer = false;

        if (!$isAdmin && $isSelf) {
            if (!in_array('student', $roles, true)) {
                return [
                    0,
                    new WP_REST_Response(['status' => 'error', 'error_code' => 'forbidden', 'message' => 'Student role required.'], 403),
                    false,
                ];
            }
        }

        if (!$isAdmin && !$isSelf) {
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response(['status' => 'error', 'error_code' => 'forbidden', 'message' => 'Not authorised to modify another student\'s practice.'], 403),
                    false,
                ];
            }
            if ($isParentRole) {
                global $wpdb;
                $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                $isLinked = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$mapTable} WHERE parent_id = %d AND student_id = %d",
                    $currentUserId,
                    $targetStudentId
                ));
                if ($isLinked > 0) {
                    $isParentViewer = true;
                } else {
                    return [
                        0,
                        new WP_REST_Response(['status' => 'error', 'error_code' => 'access_denied', 'message' => 'Not authorised to view this student.'], 403),
                        false,
                    ];
                }
            } else {
                return [
                    0,
                    new WP_REST_Response(['status' => 'error', 'error_code' => 'forbidden', 'message' => 'Cross-student access forbidden.'], 403),
                    false,
                ];
            }
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * Resolve return_to context into key, human label, and target URL.
     * Supported contexts: daily_missions, weekly_planner, refocus_home, plan, or safe relative /dashboard path.
     *
     * @param string $returnTo
     * @return array{0:string, 1:string, 2:string} [returnKey, returnLabel, returnUrl]
     */
    public function resolveReturnContext(string $returnTo): array {
        $clean = trim($returnTo);
        if ($clean === '') {
            return ['', '', ''];
        }

        switch ($clean) {
            case 'daily_missions':
                return ['daily_missions', 'Daily Missions', site_url('/dashboard#missions')];
            case 'weekly_planner':
                return ['weekly_planner', 'Weekly Planner', site_url('/dashboard/planner')];
            case 'refocus_home':
                return ['refocus_home', 'REFOCUS Home', site_url('/dashboard/refocus')];
            case 'plan':
                return ['plan', 'Study Plan', site_url('/dashboard/refocus/plan')];
            default:
                if (strpos($clean, '/dashboard') === 0 && strpos($clean, '://') === false && strpos($clean, '\\') === false) {
                    return [$clean, 'Back', site_url($clean)];
                }
                return ['', '', ''];
        }
    }

    /**
     * Extract sanitized filter arguments from request or GET globals.
     */
    protected function extractFilters(?WP_REST_Request $request = null): array {
        $source = [];
        if ($request !== null) {
            $source = $request->get_params();
        } else {
            $source = $_GET;
        }

        return [
            'exam'    => sanitize_text_field((string) ($source['exam'] ?? 'all')),
            'subject' => sanitize_text_field((string) ($source['subject'] ?? 'all')),
            'chapter' => sanitize_text_field((string) ($source['chapter'] ?? 'all')),
            'skill'   => sanitize_text_field((string) ($source['skill'] ?? 'all')),
            'status'  => sanitize_text_field((string) ($source['status'] ?? 'all')),
            'search'  => sanitize_text_field((string) ($source['q'] ?? $source['search'] ?? '')),
        ];
    }

    /**
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/map
     */
    public function getMapData(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        $filters = $this->extractFilters($request);
        $rawReturn = (string) ($request->get_param('return_to') ?: '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->mapService->getMapPayload($targetStudentId, $filters, $isParentViewer, $returnKey);
            $payload['return_to'] = $returnKey;
            $payload['return_to_label'] = $returnLabel;
            $payload['return_to_url'] = $returnUrl;
            return new WP_REST_Response($payload, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Map REST Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'server_error',
                'message'    => 'Could not load REINFORCE Map data. Please retry.',
            ], 500);
        }
    }

    /**
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/filters
     */
    public function getFiltersData(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        $user = wp_get_current_user();
        $isAdmin = user_can($user, 'manage_options') || current_user_can('manage_options');
        $hasAccess = $isAdmin
            || $this->entitlementRepo->hasAccess($targetStudentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($targetStudentId, 'full_cnm');

        if (!$hasAccess) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'reinforce_entitlement_required',
                'message'    => 'Active REINFORCE entitlement required.',
                'has_access' => false,
                'filters'    => [],
            ], 403);
        }

        try {
            $filters = $this->mapService->getFilterOptions();
            return new WP_REST_Response($filters, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'server_error',
                'message'    => 'Could not load filter options.',
            ], 500);
        }
    }

    /**
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/sets
     */
    public function listSets(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        $user = wp_get_current_user();
        $isAdmin = user_can($user, 'manage_options') || current_user_can('manage_options');
        $hasAccess = $isAdmin
            || $this->entitlementRepo->hasAccess($targetStudentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($targetStudentId, 'full_cnm');

        if (!$hasAccess) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'reinforce_entitlement_required',
                'message'    => 'Active REINFORCE entitlement required.',
                'has_access' => false,
                'sets'       => [],
                'total_sets' => 0,
            ], 403);
        }

        $filters = $this->extractFilters($request);
        $rawReturn = (string) ($request->get_param('return_to') ?: '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $sets = $this->mapService->getFilteredSets($targetStudentId, $filters, $returnKey, $isParentViewer);
            return new WP_REST_Response([
                'sets'            => $sets,
                'total_sets'      => count($sets),
                'filters'         => $filters,
                'return_to'       => $returnKey,
                'return_to_label' => $returnLabel,
                'return_to_url'   => $returnUrl,
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'server_error',
                'message'    => 'Could not load practice sets.',
            ], 500);
        }
    }

    /**
     * Web page: GET /dashboard/reinforce/map
     */
    public function showMapWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(site_url('/login?redirect_to=' . urlencode('/dashboard/reinforce/map')));
            exit;
        }

        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false);
        if ($err !== null) {
            wp_die(esc_html($err->get_data()['message'] ?? 'Access denied.'), 'Access Denied', ['response' => $err->get_status()]);
            exit;
        }

        $filters = $this->extractFilters(null);
        $rawReturn = (string) ($_GET['return_to'] ?? '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->mapService->getMapPayload($targetStudentId, $filters, $isParentViewer, $returnKey);
        } catch (Throwable $e) {
            error_log('[REINFORCE Map Web Error] ' . $e->getMessage());
            $payload = [
                'has_access'     => false,
                'student'        => ['id' => $targetStudentId, 'name' => 'Student', 'target_exam' => 'JEE'],
                'subjects'       => [],
                'total_sets'     => 0,
                'filter_options' => $this->mapService->getFilterOptions(),
                'active_filters' => $filters,
                'is_parent_view' => $isParentViewer,
                'return_to'      => $returnKey,
                'error_state'    => true,
            ];
        }

        $viewData = array_merge($payload, [
            'title'           => 'CNM REINFORCE · Topic & Practice Map',
            'breadcrumb'      => 'Workspace / REINFORCE / Topic Map',
            'context'         => 'reinforce',
            'active_target'   => 'reinforce_map',
            'studentId'       => $targetStudentId,
            'return_to'       => $returnKey,
            'return_to_label' => $returnLabel,
            'return_to_url'   => $returnUrl,
        ]);

        if ($this->view !== null) {
            echo $this->view->render('reinforce/map', $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/map', $viewData);
        }
    }
}
