<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reinforce;

use CNM\Dashboard\Services\Reinforce\ReinforceHomeService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * REINFORCE Home Controller
 *
 * Handles Web and REST endpoints for the REINFORCE Practice Home:
 * - GET /dashboard/reinforce
 * - GET /wp-json/cnm-dashboard/v1/reinforce/home
 */
class ReinforceHomeController {
    protected ReinforceHomeService $homeService;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?ReinforceHomeService $homeService = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->homeService = $homeService ?? (function_exists('cnm_app') ? cnm_app(ReinforceHomeService::class) : new ReinforceHomeService());
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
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
     * REST endpoint: GET /wp-json/cnm-dashboard/v1/reinforce/home
     */
    public function getHomeData(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        $rawReturn = (string) ($request->get_param('return_to') ?: '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->homeService->getHomePayload($targetStudentId, $isParentViewer, $returnKey);
            $payload['return_to'] = $returnKey;
            $payload['return_to_label'] = $returnLabel;
            $payload['return_to_url'] = $returnUrl;
            return new WP_REST_Response($payload, 200);
        } catch (Throwable $e) {
            error_log('[REINFORCE Home REST Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'server_error',
                'message'    => 'Could not load REINFORCE Home data. Please retry.',
            ], 500);
        }
    }

    /**
     * Web page: GET /dashboard/reinforce
     */
    public function showHomeWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(site_url('/login?redirect_to=' . urlencode('/dashboard/reinforce')));
            exit;
        }

        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false);
        if ($err !== null) {
            wp_die(esc_html($err->get_data()['message'] ?? 'Access denied.'), 'Access Denied', ['response' => $err->get_status()]);
            exit;
        }

        $rawReturn = (string) ($_GET['return_to'] ?? '');
        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext($rawReturn);

        try {
            $payload = $this->homeService->getHomePayload($targetStudentId, $isParentViewer, $returnKey);
        } catch (Throwable $e) {
            error_log('[REINFORCE Home Web Error] ' . $e->getMessage());
            $payload = [
                'has_access'       => false,
                'student'          => ['id' => $targetStudentId, 'name' => 'Student', 'target_exam' => 'JEE'],
                'stats'            => ['total_sets_available' => 0, 'sets_attempted' => 0, 'sets_completed' => 0, 'questions_attempted' => 0, 'questions_correct' => 0, 'accuracy_percentage' => 0.0, 'reassessments_pending' => 0],
                'suggested_action' => null,
                'continue_sets'    => [],
                'published_sets'   => [],
                'sets_by_subject'  => [],
                'is_parent_view'   => $isParentViewer,
                'return_to'        => $returnKey,
                'error_state'      => true,
            ];
        }

        $viewData = array_merge($payload, [
            'title'           => 'CNM REINFORCE · Practice & Problem Solving',
            'breadcrumb'      => 'Workspace / REINFORCE / Home',
            'context'         => 'reinforce',
            'active_target'   => 'reinforce_home',
            'studentId'       => $targetStudentId,
            'return_to'       => $returnKey,
            'return_to_label' => $returnLabel,
            'return_to_url'   => $returnUrl,
        ]);

        if ($this->view !== null) {
            echo $this->view->render('reinforce/home', $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/home', $viewData);
        }
    }
}
