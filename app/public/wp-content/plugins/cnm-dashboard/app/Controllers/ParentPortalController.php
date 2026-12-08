<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Parent\ParentActionService;
use CNM\Dashboard\Services\Parent\ParentDashboardService;
use CNM\Dashboard\Services\Parent\ParentDigestService;
use CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Parent Portal & Student Link-Consent Controller
 *
 * Handles:
 * - Parent OTP Signup / Login web page (`/parent/signup`) & REST endpoints (`/parent/otp/send|verify`)
 * - 2-step consent-bound linking & student "Who can see my data" endpoints (`/student/parent-links*`)
 * - Parent unlinking (`/parent/unlink-child`)
 * - Mentor callback & PTM booking (`/parent/callback-request`, `/parent/ptm-booking`)
 * - Parent notification preferences, logs & digest (`/parent/notification-prefs`, `/parent/notifications`, `/parent/digest/run`)
 * - Parent-owned UI language preference (`/parent/preferences/lang`)
 */
class ParentPortalController
{
    protected View $view;
    protected AssetManager $assets;
    protected ParentDashboardService $dashboardSvc;
    protected ParentOnboardingAndConsentService $onboardingSvc;
    protected ParentActionService $actionSvc;
    protected ParentDigestService $digestSvc;

    public function __construct(
        ?View $view = null,
        ?AssetManager $assets = null,
        ?ParentDashboardService $dashboardSvc = null,
        ?ParentOnboardingAndConsentService $onboardingSvc = null,
        ?ParentActionService $actionSvc = null,
        ?ParentDigestService $digestSvc = null
    ) {
        $this->view          = $view ?? cnm_app(View::class);
        $this->assets        = $assets ?? cnm_app(AssetManager::class);
        $this->dashboardSvc  = $dashboardSvc ?? new ParentDashboardService();
        $this->onboardingSvc = $onboardingSvc ?? new ParentOnboardingAndConsentService();
        $this->actionSvc     = $actionSvc ?? new ParentActionService();
        $this->digestSvc     = $digestSvc ?? new ParentDigestService();
    }

    /**
     * Web: GET /parent/signup — Parent OTP Signup & Sign-In screen.
     */
    public function showParentOtpSignupWeb(array $params = []): void
    {
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            if ($user && AuthorizationService::isParentUser($user)) {
                wp_safe_redirect(home_url('/parent'));
                exit;
            }
        }

        echo $this->view->render('auth/parent-otp-signup', [
            'title'          => 'Parent Sign Up & OTP Login — CNM Parent OS',
            'otpNonce'       => wp_create_nonce('cnm_otp_auth'),
            'otpSendUrl'     => rest_url('cnm-dashboard/v1/parent/otp/send'),
            'otpVerifyUrl'   => rest_url('cnm-dashboard/v1/parent/otp/verify'),
            'isAuthPage'     => true,
        ], 'layouts/dashboard');
    }

    /**
     * Public REST: POST /parent/otp/send
     */
    public function sendParentOtp(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $csrf = $this->verifyOtpCsrf($request);
        if (is_wp_error($csrf)) {
            return $csrf;
        }

        $params = $this->extractJsonOrParams($request);
        $mobile = (string) ($params['mobile'] ?? '');
        $res = $this->onboardingSvc->sendParentOtp($mobile);

        return $this->toOtpResponse($res);
    }

    /**
     * Public REST: POST /parent/otp/verify
     */
    public function verifyParentOtp(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $csrf = $this->verifyOtpCsrf($request);
        if (is_wp_error($csrf)) {
            return $csrf;
        }

        $params   = $this->extractJsonOrParams($request);
        $mobile   = (string) ($params['mobile'] ?? '');
        $otp      = (string) ($params['otp'] ?? '');
        $fullName = (string) ($params['full_name'] ?? $params['name'] ?? '');
        $email    = (string) ($params['email'] ?? '');

        $res = $this->onboardingSvc->verifyParentOtp($mobile, $otp, $fullName, $email);
        return $this->toOtpResponse($res);
    }

    /**
     * Parent REST: POST /parent/link-request (always enforces 2-step consent-bound flow)
     */
    public function createLinkRequest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId = (int) get_current_user_id();
        $params   = $this->extractJsonOrParams($request);
        $code     = (string) ($params['parent_share_code'] ?? $params['share_code'] ?? '');
        $rel      = (string) ($params['relationship_type'] ?? 'Parent');

        $res = $this->onboardingSvc->initiateLinkRequest($parentId, $code, $rel, true);
        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Parent REST: POST /parent/unlink-child
     */
    public function unlinkChild(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId  = (int) get_current_user_id();
        $params    = $this->extractJsonOrParams($request);
        $studentId = (int) ($params['student_id'] ?? 0);
        $reason    = (string) ($params['reason'] ?? 'Unlinked by parent');

        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'invalid_student_id', 'message' => 'Valid student_id is required.'], 400);
        }

        if (!AuthorizationService::checkParentMapping($parentId, $studentId) && !current_user_can('manage_options')) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Student is not linked to your parent account.'], 403);
        }

        $res = $this->onboardingSvc->revokeLink($parentId, $parentId, $studentId, $reason);
        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Parent REST: POST /parent/callback-request
     */
    public function requestCallback(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId  = (int) get_current_user_id();
        $isAdmin   = current_user_can('manage_options');
        $params    = $this->extractJsonOrParams($request);
        $studentId = (int) ($params['student_id'] ?? 0);

        $res = $this->actionSvc->requestMentorCallback($parentId, $studentId, $params, $isAdmin);
        $status = (int) ($res['status'] ?? 201);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Parent REST: POST /parent/ptm-booking
     */
    public function bookPtm(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId  = (int) get_current_user_id();
        $isAdmin   = current_user_can('manage_options');
        $params    = $this->extractJsonOrParams($request);
        $studentId = (int) ($params['student_id'] ?? 0);

        $res = $this->actionSvc->bookPtmMeeting($parentId, $studentId, $params, $isAdmin);
        $status = (int) ($res['status'] ?? 201);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Parent REST: GET /parent/ptm-booking
     */
    public function listBookings(WP_REST_Request $request): WP_REST_Response
    {
        $parentId = (int) get_current_user_id();
        if ($parentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $studentId = (int) ($request->get_param('student_id') ?: 0);
        $isAdmin   = current_user_can('manage_options');
        if ($studentId <= 0 || (!$isAdmin && !AuthorizationService::checkParentMapping($parentId, $studentId))) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden'], 403);
        }

        return new WP_REST_Response([
            'success'  => true,
            'bookings' => $this->actionSvc->listBookings($parentId, $studentId, $isAdmin),
        ], 200);
    }

    /**
     * Parent REST: POST /parent/notification-prefs
     */
    public function saveNotificationPrefs(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId = (int) get_current_user_id();
        $params   = $this->extractJsonOrParams($request);
        $prefs    = $this->dashboardSvc->saveNotificationPrefs($parentId, $params);

        return new WP_REST_Response([
            'success' => true,
            'prefs'   => $prefs,
            'message' => 'Notification preferences saved.',
        ], 200);
    }

    /**
     * Parent REST: POST /parent/preferences/lang
     * Persists parent's OWN UI language preference without touching child's usermeta.
     */
    public function updateParentLanguage(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId = (int) get_current_user_id();
        $params   = $this->extractJsonOrParams($request);
        $lang     = (string) ($params['lang'] ?? 'en');
        if (!in_array(strtolower(trim($lang)), ['en', 'hi'], true)) {
            return new WP_REST_Response(['success' => false, 'error' => 'invalid_lang', 'message' => 'Language must be en or hi.'], 422);
        }

        $res = $this->dashboardSvc->setParentUiLang($parentId, $lang);
        return new WP_REST_Response($res, 200);
    }

    /**
     * Parent REST: GET /parent/notifications
     */
    public function getNotificationLogs(WP_REST_Request $request): WP_REST_Response
    {
        $parentId = (int) get_current_user_id();
        if ($parentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $data = $this->dashboardSvc->getNotificationLogs($parentId, 30);
        return new WP_REST_Response(array_merge(['success' => true], $data), 200);
    }

    /**
     * Parent REST: POST /parent/digest/run
     */
    public function runDigestNow(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireParentAndNonce($request);
        if ($authErr !== null) {
            return $authErr;
        }

        $parentId  = (int) get_current_user_id();
        $params    = $this->extractJsonOrParams($request);
        $studentId = (int) ($params['student_id'] ?? 0);

        if ($studentId <= 0 || (!AuthorizationService::checkParentMapping($parentId, $studentId) && !current_user_can('manage_options'))) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden'], 403);
        }

        $res = $this->digestSvc->generateAndDispatchWeeklyDigest($parentId, $studentId, true);
        return new WP_REST_Response($res, !empty($res['success']) ? 200 : 400);
    }

    /**
     * Student REST: GET /student/parent-links ("Who can see my data")
     */
    public function getStudentParentLinks(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = $this->requireStudentActor($request, false);
        if ($studentId instanceof WP_REST_Response) {
            return $studentId;
        }

        return new WP_REST_Response([
            'success' => true,
            'data'    => $this->onboardingSvc->getStudentVisibilityOverview($studentId),
        ], 200);
    }

    /**
     * Student REST: POST /student/parent-links/generate-code
     */
    public function generateStudentShareCode(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = $this->requireStudentActor($request, true);
        if ($studentId instanceof WP_REST_Response) {
            return $studentId;
        }

        $res = $this->onboardingSvc->generateSingleUseShareCode($studentId);
        return new WP_REST_Response($res, 200);
    }

    /**
     * Student REST: POST /student/parent-links/{id}/approve
     */
    public function approveParentLink(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = $this->requireStudentActor($request, true);
        if ($studentId instanceof WP_REST_Response) {
            return $studentId;
        }

        $requestId = (int) $request->get_param('id');
        $res = $this->onboardingSvc->approveLinkRequest($studentId, $requestId);
        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Student REST: POST /student/parent-links/{id}/reject
     */
    public function rejectParentLink(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = $this->requireStudentActor($request, true);
        if ($studentId instanceof WP_REST_Response) {
            return $studentId;
        }

        $requestId = (int) $request->get_param('id');
        $res = $this->onboardingSvc->rejectLinkRequest($studentId, $requestId);
        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    /**
     * Student REST: POST /student/parent-links/{id}/revoke
     * `{id}` is the `parent_id` to unlink from the student's account.
     */
    public function revokeParentLink(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = $this->requireStudentActor($request, true);
        if ($studentId instanceof WP_REST_Response) {
            return $studentId;
        }

        $parentId = (int) $request->get_param('id');
        $params   = $this->extractJsonOrParams($request);
        $reason   = (string) ($params['reason'] ?? 'Revoked by student');

        $res = $this->onboardingSvc->revokeLink($studentId, $parentId, $studentId, $reason);
        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        return new WP_REST_Response($res, $status);
    }

    protected function requireParentAndNonce(WP_REST_Request $request): ?WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $user = get_userdata($userId);
        $isParentOrAdmin = ($user && AuthorizationService::isParentUser($user))
            || user_can($userId, 'manage_options');
        if (!$isParentOrAdmin) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Parent account required.'], 403);
        }

        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');
        if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response(['success' => false, 'error' => 'invalid_nonce', 'message' => 'CSRF nonce verification failed.'], 403);
        }

        return null;
    }

    protected function requireStudentActor(WP_REST_Request $request, bool $verifyNonce): int|WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $user = get_userdata($userId);
        if (!$user || (AuthorizationService::isParentUser($user) && !AuthorizationService::isStudentUser($user) && !user_can($userId, 'manage_options'))) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Only the student may manage parent access.'], 403);
        }

        if ($verifyNonce) {
            $nonce = $request->get_header('x-wp-nonce')
                ?: $request->get_header('x_wp_nonce')
                ?: $request->get_param('_wpnonce');
            if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
                return new WP_REST_Response(['success' => false, 'error' => 'invalid_nonce', 'message' => 'CSRF nonce verification failed.'], 403);
            }
        }

        return $userId;
    }

    protected function verifyOtpCsrf(WP_REST_Request $request): true|WP_Error
    {
        $secFetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($secFetchSite === 'cross-site') {
            return new WP_Error('cnm_otp_cross_site', 'Cross-site OTP requests are not allowed.', ['status' => 403]);
        }

        $nonce = (string) ($request->get_param('nonce')
            ?: $request->get_param('cnm_otp_nonce')
            ?: $request->get_header('X-CNM-OTP-Nonce')
            ?: $request->get_header('X-WP-Nonce')
            ?: '');

        $valid = ($nonce !== '') && (
            (bool) wp_verify_nonce($nonce, 'cnm_otp_auth')
            || (bool) wp_verify_nonce($nonce, 'wp_rest')
        );
        if (!$valid) {
            return new WP_Error('cnm_otp_invalid_nonce', 'Security check failed. Please refresh and try again.', ['status' => 403]);
        }
        return true;
    }

    protected function toOtpResponse(array $res): WP_REST_Response
    {
        $status = (int) ($res['status'] ?? (!empty($res['ok']) ? 200 : 400));
        $payload = $res;
        unset($payload['status']);
        $response = new WP_REST_Response($payload, $status);
        if (!empty($res['retry_after'])) {
            $response->header('Retry-After', (string) (int) $res['retry_after']);
        }
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractJsonOrParams(WP_REST_Request $request): array
    {
        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params) || empty($params)) {
            $params = $request->get_params();
        }
        return is_array($params) ? $params : [];
    }
}
