<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\StudentAccountService;
use CNM\Dashboard\App\View;
use InvalidArgumentException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for Student Profile & Account Hub.
 *
 * Enforces:
 * - 401 Unauthorized for unauthenticated requests.
 * - 403 Forbidden for missing/invalid REST nonces.
 * - 403 Forbidden for cross-student tampering (with verified linked-parent GET exemption).
 * - Strict Admission Lock (no changes to target_exam, target_year, academic_class).
 * - Observer isolation: observers cannot mutate profile, parent share code, or sessions.
 */
class StudentAccountController
{
    protected StudentAccountService $accountService;
    protected ?View $view;

    public function __construct(?StudentAccountService $accountService = null, ?View $view = null)
    {
        $this->accountService = $accountService ?? new StudentAccountService();
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(defined('CNM_DASHBOARD_DIR') ? CNM_DASHBOARD_DIR . 'templates' : dirname(__DIR__, 2) . '/templates'));
    }

    /**
     * Web page: render /dashboard/profile
     *
     * @return void
     */
    public function showProfileWeb()
    {
        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url());
            exit;
        }

        $studentId = $currentUserId;
        if (isset($_COOKIE['cnm_admin_switched_student_id']) && is_numeric($_COOKIE['cnm_admin_switched_student_id'])) {
            $switchedId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switchedId > 0 && current_user_can('manage_options')) {
                $studentId = $switchedId;
            }
        }

        $accountData = function_exists('cnm_get_student_account_view_data')
            ? cnm_get_student_account_view_data($studentId)
            : [];

        $activeTab = sanitize_key((string) ($_GET['tab'] ?? 'overview'));
        if (!in_array($activeTab, ['overview', 'programs', 'connections', 'security'], true)) {
            $activeTab = 'overview';
        }

        $viewData = [
            'active_target' => 'profile',
            'breadcrumb'    => 'Workspace / Profile & Account',
            'title'         => 'Profile & Account — CNM',
            'accountData'   => $accountData,
            'studentId'     => $studentId,
            'activeTab'     => $activeTab,
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/profile', $viewData, 'layouts/student-shell');
            return;
        }

        $tpl = dirname(__DIR__, 2) . '/templates/dashboard/profile.php';
        if (file_exists($tpl)) {
            extract($viewData);
            include $tpl;
            return;
        }

        echo "Profile & Account Hub";
    }

    /**
     * REST GET /student/account
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function getAccount(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        $data = function_exists('cnm_get_student_account_view_data')
            ? cnm_get_student_account_view_data($studentId)
            : [];

        return new WP_REST_Response([
            'success' => true,
            'data'    => $data,
        ], 200);
    }

    /**
     * REST POST /student/account/profile
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function updateProfile(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot modify student profile.', ['status' => 403]);
        }

        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = $request->get_params();
        }

        try {
            $res = $this->accountService->updateProfile($studentId, (array) $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => $e->getCode() ?: 422]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * REST POST /student/account/share-code/regenerate
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function regenerateShareCode(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot regenerate share codes.', ['status' => 403]);
        }

        try {
            $res = $this->accountService->regenerateParentShareCode($studentId);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => 400]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * Authenticate request and verify student ownership.
     *
     * @param WP_REST_Request $request
     * @return array|WP_Error ['user_id' => int, 'student_id' => int]
     */
    protected function authenticateRequest(WP_REST_Request $request)
    {
        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            return new WP_Error(
                'rest_not_logged_in',
                'You must be logged in to access student account details.',
                ['status' => 401]
            );
        }

        $nonce = $request->get_header('x_wp_nonce') ?: $request->get_param('_wpnonce');
        if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_Error(
                'rest_forbidden_context',
                'Invalid or expired security token.',
                ['status' => 403]
            );
        }

        $paramStudentId = $request->get_param('student_id');
        $studentId = ($paramStudentId !== null && is_numeric($paramStudentId))
            ? (int) $paramStudentId
            : $currentUserId;

        // Verify cross-student boundary: only self, switched admin, or authorized observers on GET
        if ($studentId !== $currentUserId) {
            $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
            $isSwitched = $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] === $studentId;

            // Non-admin attempting to modify another student
            if ($request->get_method() !== 'GET') {
                if (!$isAdmin && !$isSwitched) {
                    return new WP_Error(
                        'rest_cannot_modify',
                        'Cannot modify profile for another student.',
                        ['status' => 403]
                    );
                }
            } else {
                // GET request: verify authorized observer (linked parent or admin/switched)
                if (!$isAdmin && !$isSwitched) {
                    $currentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
                    $isParentRole = function_exists('cnm_user_has_parent_role')
                        ? cnm_user_has_parent_role($currentUser)
                        : ($currentUser && (in_array('cnm_parent', (array) $currentUser->roles, true) || in_array('parent', (array) $currentUser->roles, true)));

                    $isAuthorizedParent = false;
                    if ($isParentRole) {
                        global $wpdb;
                        $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                        $isAuthorizedParent = ((int) $wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM {$mapTable} WHERE parent_id = %d AND student_id = %d",
                            $currentUserId,
                            $studentId
                        ))) > 0;
                    }

                    if (!$isAuthorizedParent) {
                        return new WP_Error(
                            'rest_cannot_modify',
                            'Cannot view or modify account details for another student.',
                            ['status' => 403]
                        );
                    }
                }
            }
        }

        return [
            'user_id'    => $currentUserId,
            'student_id' => $studentId,
        ];
    }
}
