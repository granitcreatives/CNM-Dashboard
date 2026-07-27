<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\BetaOperationsService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use WP_REST_Request;
use WP_REST_Response;

/**
 * BetaAdminController — Controller orchestrating Beta Operations, Feedback Submission,
 * Error Diagnostic logging, and Beta Analytics reporting.
 */
class BetaAdminController {
    protected BetaOperationsService $betaService;
    protected AuthorizationService $authz;
    protected View $view;

    public function __construct(BetaOperationsService $betaService, AuthorizationService $authz, View $view) {
        $this->betaService = $betaService;
        $this->authz       = $authz;
        $this->view        = $view;
    }

    /**
     * Web Route: Render the Beta Operations Admin Dashboard.
     *
     * @param array $params
     * @return void
     */
    public function index(array $params = []): void {
        if (!is_user_logged_in() || !$this->authz->hasRole('administrator')) {
            wp_die('Unauthorized access to Beta Operations Panel.', 'Forbidden', ['response' => 403]);
        }

        $assets = cnm_app(AssetManager::class);

        echo $this->view->render('admin/beta-operations', [
            'title'       => 'CNM Student OS - Beta Operations',
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $assets->getScriptUrl('js/app.js'),
        ], 'layouts/dashboard');
    }

    /**
     * REST POST Endpoint: Submit Student Feedback.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitFeedback(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized.'], 401);
        }

        $params   = $request->get_json_params() ?: $request->get_body_params();
        $type     = sanitize_key($params['feedback_type'] ?? 'suggestion');
        $context  = sanitize_text_field($params['page_context'] ?? 'dashboard');
        $comment  = sanitize_textarea_field($params['comment'] ?? '');
        $ua       = sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? '');

        if (empty($comment)) {
            return new WP_REST_Response(['error' => 'Comment cannot be empty.'], 400);
        }

        $id = $this->betaService->submitFeedback($studentId, $type, $context, $comment, $ua);

        return new WP_REST_Response([
            'success'     => (bool) $id,
            'feedback_id' => $id,
            'message'     => 'Feedback logged successfully.',
        ], 200);
    }

    /**
     * REST POST Endpoint: Log Client Error.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function logError(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        $params    = $request->get_json_params() ?: $request->get_body_params();

        $type    = sanitize_text_field($params['error_type'] ?? 'JS_ERROR');
        $msg     = sanitize_textarea_field($params['message'] ?? 'Unknown Error');
        $trace   = sanitize_textarea_field($params['stack_trace'] ?? '');
        $url     = sanitize_text_field($params['page_url'] ?? '');

        $id = $this->betaService->logError($studentId, $type, $msg, $trace, $url);

        return new WP_REST_Response(['success' => (bool) $id, 'error_id' => $id], 200);
    }

    /**
     * REST GET Endpoint: Admin Beta Analytics.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getBetaStats(WP_REST_Request $request): WP_REST_Response {
        if (!is_user_logged_in() || !$this->authz->hasRole('administrator')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $summary = $this->betaService->getAnalyticsSummary();
        return new WP_REST_Response(['success' => true, 'summary' => $summary], 200);
    }

    /**
     * REST GET Endpoint: Generate Automated Beta Review Report.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function generateReport(WP_REST_Request $request): WP_REST_Response {
        if (!is_user_logged_in() || !$this->authz->hasRole('administrator')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $report = $this->betaService->generateBetaReport();
        return new WP_REST_Response(['success' => true, 'report' => $report], 200);
    }
}
