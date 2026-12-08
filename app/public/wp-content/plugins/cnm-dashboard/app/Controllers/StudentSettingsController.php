<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\StudentSettingsService;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use InvalidArgumentException;
use Throwable;

/**
 * Controller for Student Dashboard Settings Hub & End-to-End Preferences.
 *
 * Handles:
 * - Web route: GET /dashboard/settings
 * - REST endpoints:
 *   - GET  /student/settings
 *   - POST /student/settings
 *   - POST /student/settings/password
 *   - POST /student/settings/sessions/revoke-others
 *   - POST /student/settings/mentor-share/revoke
 *   - POST /student/settings/reset
 *
 * Security:
 * - 401 Unauthorized for unauthenticated calls.
 * - 403 Forbidden for missing or invalid nonces.
 * - 403 Forbidden for cross-student tampering.
 * - Observer isolation: observers cannot mutate passwords, sessions, or persistent settings.
 */
class StudentSettingsController
{
    protected StudentSettingsService $settingsService;
    protected ?View $view;

    public function __construct(?StudentSettingsService $settingsService = null, ?View $view = null)
    {
        $this->settingsService = $settingsService ?? new StudentSettingsService();
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(defined('CNM_DASHBOARD_DIR') ? CNM_DASHBOARD_DIR . 'templates' : dirname(__DIR__, 2) . '/templates'));
    }

    /**
     * Web page: render /dashboard/settings
     *
     * @return void
     */
    public function showSettingsWeb()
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

        $settingsData = cnm_get_student_settings_view_data($studentId);

        $viewData = [
            'active_target' => 'settings',
            'breadcrumb'    => 'Workspace / Settings',
            'title'         => 'Settings — CNM',
            'settingsData'  => $settingsData,
            'studentId'     => $studentId,
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/settings', $viewData, 'layouts/student-shell');
            return;
        }

        $tpl = dirname(__DIR__, 2) . '/templates/dashboard/settings.php';
        if (file_exists($tpl)) {
            extract($viewData);
            include $tpl;
            return;
        }

        echo "Settings Hub";
    }

    /**
     * REST GET /student/settings
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function getSettings(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        $data = cnm_get_student_settings_view_data($studentId);
        return new WP_REST_Response([
            'success' => true,
            'data'    => $data,
        ], 200);
    }

    /**
     * REST POST /student/settings
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function updateSettings(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        $params = $request->get_params();

        try {
            $res = $this->settingsService->updatePreferences($studentId, $params);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => 422]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * REST POST /student/settings/password
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function updatePassword(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot change student passwords.', ['status' => 403]);
        }

        $currentPass = (string) ($request->get_param('current_password') ?? '');
        $newPass = (string) ($request->get_param('new_password') ?? '');

        if ($currentPass === '' || $newPass === '') {
            return new WP_Error('missing_params', 'Current and new password are required.', ['status' => 422]);
        }

        try {
            $res = $this->settingsService->updatePassword($studentId, $currentPass, $newPass);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_password', $e->getMessage(), ['status' => (int)$e->getCode() ?: 422]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * REST POST /student/settings/sessions/revoke-others
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function revokeOtherSessions(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot revoke sessions.', ['status' => 403]);
        }

        try {
            $res = $this->settingsService->revokeOtherSessions($studentId);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_request', $e->getMessage(), ['status' => 400]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * REST POST /student/settings/mentor-share/revoke
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function revokeMentorShare(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $currentUserId = $auth['user_id'];
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot revoke mentor shares.', ['status' => 403]);
        }

        $snapshotUid = sanitize_text_field((string)($request->get_param('snapshot_uid') ?: $request->get_param('share_id') ?: ''));
        if ($snapshotUid === '') {
            return new WP_Error('missing_snapshot_uid', 'Snapshot UID is required.', ['status' => 400]);
        }

        try {
            $res = $this->settingsService->revokeMentorShare($currentUserId, $studentId, $snapshotUid);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => 400]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'An unexpected server error occurred. Please try again.');
        }
    }

    /**
     * REST POST /student/settings/reset
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function resetDefaults(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $studentId = $auth['student_id'];

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_Error('rest_forbidden', 'Observer accounts cannot reset preferences.', ['status' => 403]);
        }

        try {
            $res = $this->settingsService->resetDefaults($studentId);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_request', $e->getMessage(), ['status' => 400]);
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
                'You must be logged in to access student settings.',
                ['status' => 401]
            );
        }

        $nonce = $request->get_header('x_wp_nonce') ?: $request->get_param('_wpnonce');
        if (empty($nonce) || !wp_verify_nonce((string)$nonce, 'wp_rest')) {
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
                        'Cannot modify settings for another student.',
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
                            'Cannot view or modify settings for another student.',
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
