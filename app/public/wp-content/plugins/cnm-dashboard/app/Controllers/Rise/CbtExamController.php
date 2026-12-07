<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Rise;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rise\CbtExamEngineService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for DB-Backed NTA CBT Exam Engine.
 *
 * Web Routes:
 *  - GET /dashboard/rise/cbt                 (CBT Mock Series Hub / Auto-Launcher)
 *  - GET /dashboard/rise/cbt/attempt/{uid}   (NTA CBT Examination Cockpit & Post-Submit Review)
 *
 * REST API Endpoints (/wp-json/cnm-dashboard/v1/rise/cbt/*):
 *  - GET  /rise/cbt/tests
 *  - POST /rise/cbt/attempts/start
 *  - GET  /rise/cbt/attempts/{uid}
 *  - POST /rise/cbt/attempts/{uid}/response
 *  - POST /rise/cbt/attempts/{uid}/submit
 *  - GET  /rise/cbt/history
 */
class CbtExamController
{
    protected CbtExamEngineService $service;
    protected ?AuthorizationService $auth;
    protected View $view;

    public function __construct(
        ?CbtExamEngineService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->auth    = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->service = $service ?? new CbtExamEngineService(null, $this->auth);
        $this->view    = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(CNM_DASHBOARD_DIR . 'templates'));
    }

    protected function fail(Throwable $e): WP_REST_Response
    {
        if ($e instanceof InvalidArgumentException) {
            $code = 400;
        } elseif ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 600) {
            $code = (int) $e->getCode();
        } else {
            $code = 500;
            error_log('[CNM CBT Error] ' . $e->getMessage());
        }

        $msg  = $code === 500 ? 'An unexpected server error occurred in the CBT exam engine.' : $e->getMessage();
        $slug = 'cbt_error';
        if ($code === 503) {
            $slug = 'cbt_unavailable';
        } elseif ($code === 409) {
            $slug = 'cbt_attempt_sealed';
        } elseif ($code === 403) {
            $slug = str_contains($msg, 'Parent') ? 'parent_write_forbidden'
                : (str_contains($msg, 'trial') ? 'trial_expired_upgrade_required' : 'rise_entitlement_required');
        } elseif ($code === 401) {
            $slug = 'authentication_required';
        } elseif ($code === 404) {
            $slug = 'cbt_not_found';
        }

        return new WP_REST_Response([
            'status'     => 'error',
            'error_code' => $slug,
            'message'    => $msg,
        ], $code);
    }

    protected function resolveTargetStudentId(?WP_REST_Request $request, int $currentUserId): int
    {
        if ($request) {
            $target = (int) ($request->get_param('student_id') ?: $request->get_param('target_student_id') ?: 0);
            if ($target > 0) {
                return $target;
            }
        }
        if (isset($_GET['student_id']) && (int) $_GET['student_id'] > 0) {
            return (int) $_GET['student_id'];
        }
        if (user_can($currentUserId, 'manage_options') && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            return (int) $_COOKIE['cnm_admin_switched_student_id'];
        }
        return $currentUserId;
    }

    protected function isParentUser(int $userId): bool
    {
        $user = get_userdata($userId);
        return $user && in_array('parent', (array) $user->roles, true) && !user_can($userId, 'manage_options');
    }

    // =========================================================================
    // Web Routes
    // =========================================================================

    /**
     * Web: GET /dashboard/rise/cbt
     * Renders NTA CBT Mock Series Hub & Launcher (or opens attempt if ?attempt= passed).
     */
    public function showCbtHubWeb($params = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rise/cbt'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $isParent        = $this->isParentUser($currentUserId);

        if (!empty($_GET['attempt'])) {
            return $this->showCbtCockpitWeb(['uid' => sanitize_text_field((string) $_GET['attempt'])]);
        }

        try {
            $catalog = $this->service->getCatalogPayload($currentUserId, $targetStudentId, $isParent);
        } catch (Throwable $e) {
            return $this->renderAccessErrorPage($e, $currentUserId, $targetStudentId, $isParent);
        }

        $innerContent = $this->view->render('rise/cbt-cockpit', [
            'mode'           => 'hub',
            'catalog'        => $catalog,
            'attempt'        => null,
            'studentId'      => $targetStudentId,
            'is_parent_view' => $isParent,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · NTA 3-Hr CBT Mock Series',
            'breadcrumb'    => 'RISE / NTA CBT Mock Series',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web: GET /dashboard/rise/cbt/attempt/{uid}
     * Renders the active NTA CBT Cockpit or graded Post-Submit Scorecard.
     */
    public function showCbtCockpitWeb($params = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url($_SERVER['REQUEST_URI'] ?? '/dashboard/rise/cbt'));
            exit;
        }

        $uid = '';
        if (is_array($params) && !empty($params['uid'])) {
            $uid = sanitize_text_field((string) $params['uid']);
        } elseif (!empty($_GET['uid'])) {
            $uid = sanitize_text_field((string) $_GET['uid']);
        } else {
            $parts = explode('/', trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/'));
            $uid   = sanitize_text_field((string) (end($parts) ?: ''));
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $isParent        = $this->isParentUser($currentUserId);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_cockpit');
            $attempt = $this->service->getAttemptState($uid, $targetStudentId, $isParent);
            $catalog = $this->service->getCatalogPayload($currentUserId, $targetStudentId, $isParent);
        } catch (Throwable $e) {
            return $this->renderAccessErrorPage($e, $currentUserId, $targetStudentId, $isParent);
        }

        $innerContent = $this->view->render('rise/cbt-cockpit', [
            'mode'           => ($attempt['status'] === 'submitted') ? 'results' : 'cockpit',
            'catalog'        => $catalog,
            'attempt'        => $attempt,
            'studentId'      => $targetStudentId,
            'is_parent_view' => $isParent,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · NTA CBT Cockpit',
            'breadcrumb'    => 'RISE / NTA CBT Cockpit',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    protected function renderAccessErrorPage(Throwable $e, int $currentUserId, int $targetStudentId, bool $isParent): string
    {
        $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if ($isParent || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
            wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
            exit;
        }
        if (function_exists('status_header')) {
            status_header((int) ($e->getCode() ?: 403));
        }
        $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
            ? cnm_render_pro_upgrade_gate_html([
                'program'              => 'rise',
                'subtool_title'        => 'NTA 3-Hr CBT Mock Series',
                'legacy_error_message' => $e->getMessage(),
            ])
            : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $cardHtml,
            'title'         => 'CNM RISE · NTA CBT Mock Series',
            'breadcrumb'    => 'RISE / NTA CBT Mock Series',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);
        echo $html;
        return $html;
    }

    // =========================================================================
    // REST API Endpoints (/wp-json/cnm-dashboard/v1/rise/cbt/*)
    // =========================================================================

    public function listTests(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $isParent        = $this->isParentUser($currentUserId);
        $examStream      = $request->get_param('exam_stream') ? sanitize_text_field((string) $request->get_param('exam_stream')) : null;

        try {
            $payload = $this->service->getCatalogPayload($currentUserId, $targetStudentId, $isParent, $examStream);
            return new WP_REST_Response(['status' => 'success', 'data' => $payload], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function startAttempt(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body            = (array) ($request->get_json_params() ?: $request->get_params());
        $testId          = (int) ($body['test_id'] ?? $request->get_param('test_id') ?? 0);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            if ($testId <= 0 && !empty($body['test_slug'])) {
                $this->service->getRepository()->ensureStarterBankSeeded();
                $found = $this->service->getRepository()->getTestBySlug(sanitize_text_field((string) $body['test_slug']));
                $testId = (int) ($found['id'] ?? 0);
            }
            $result = $this->service->startAttempt($targetStudentId, $testId);
            return new WP_REST_Response(
                ['status' => 'success', 'data' => $result],
                !empty($result['created']) ? 201 : 200
            );
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getAttempt(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $isParent        = $this->isParentUser($currentUserId);
        $uid             = sanitize_text_field((string) $request->get_param('uid'));

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_cockpit');
            $attempt = $this->service->getAttemptState($uid, $targetStudentId, $isParent);
            return new WP_REST_Response(['status' => 'success', 'data' => ['attempt' => $attempt]], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function saveResponse(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid             = sanitize_text_field((string) $request->get_param('uid'));
        $body            = (array) ($request->get_json_params() ?: $request->get_params());

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->saveResponse($uid, $targetStudentId, $body);
            return new WP_REST_Response(['status' => 'success', 'data' => $result], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function submitAttempt(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid             = sanitize_text_field((string) $request->get_param('uid'));

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $attempt = $this->service->submitAttempt($uid, $targetStudentId);
            return new WP_REST_Response(['status' => 'success', 'data' => ['attempt' => $attempt]], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getHistory(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId   = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $isParent        = $this->isParentUser($currentUserId);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_home_preview');
            $history = $this->service->getRepository()->listAttemptsForStudent($targetStudentId, 30);
            return new WP_REST_Response([
                'status' => 'success',
                'data'   => [
                    'history'        => $history,
                    'is_parent_view' => $isParent,
                ],
            ], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
