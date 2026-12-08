<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Rise;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rise\RiseRehearsalService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for RISE Timed Rehearsal Engine (Slice 8).
 *
 * Web Routes:
 *  - GET /dashboard/rise                     (Performance Home & Setup)
 *  - GET /dashboard/rise/rehearsal/{uid}     (Examination Cockpit)
 *  - GET /dashboard/rise/rehearsal/{uid}/results (Results & Debrief)
 *
 * REST Endpoints (/wp-json/cnm-dashboard/v1/rise/*):
 *  - GET  /rise/home
 *  - POST /rise/rehearsal/start
 *  - GET  /rise/rehearsal/{uid}
 *  - POST /rise/rehearsal/{uid}/answer
 *  - POST /rise/rehearsal/{uid}/flag
 *  - POST /rise/rehearsal/{uid}/submit
 *  - POST /rise/rehearsal/{uid}/debrief
 *  - GET  /rise/history
 */
class RiseRehearsalController
{
    protected RiseRehearsalService $service;
    protected ?AuthorizationService $auth;
    protected View $view;

    public function __construct(
        ?RiseRehearsalService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->service = $service ?? new RiseRehearsalService(null, $this->auth);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(CNM_DASHBOARD_DIR . 'templates'));
    }

    protected function fail(Throwable $e): WP_REST_Response
    {
        if ($e instanceof InvalidArgumentException) {
            $code = 400;
        } elseif ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 600) {
            $code = (int)$e->getCode();
        } else {
            $code = 500;
            error_log('[RISE Error] ' . $e->getMessage());
        }

        $msg = $code === 500 ? 'An unexpected server error occurred in RISE.' : $e->getMessage();
        $slug = 'rise_error';
        if ($code === 503) {
            $slug = 'rise_unavailable';
        } elseif ($code === 409) {
            $slug = stripos($msg, 'stale') !== false ? 'stale_rehearsal' : 'replay_conflict';
        } elseif ($code === 403) {
            if (strpos($msg, 'expired') !== false || strpos($msg, 'trial') !== false) {
                $slug = 'trial_expired_upgrade_required';
            } else {
                $slug = strpos($msg, 'Parent') !== false ? 'parent_write_forbidden' : (strpos($msg, 'entitlement') !== false ? 'rise_entitlement_required' : 'access_denied');
            }
        } elseif ($code === 401) {
            $slug = 'authentication_required';
        } elseif ($code === 404) {
            $slug = 'rehearsal_not_found';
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
            $target = (int)($request->get_param('student_id') ?: $request->get_param('target_student_id') ?: 0);
            if ($target > 0) {
                return $target;
            }
        }

        if (isset($_GET['student_id']) && (int)$_GET['student_id'] > 0) {
            return (int)$_GET['student_id'];
        }

        if (user_can($currentUserId, 'manage_options') && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            return (int)$_COOKIE['cnm_admin_switched_student_id'];
        }

        return $currentUserId;
    }

    protected function extractMutationOptions(WP_REST_Request $request, array $body): array
    {
        $options = [];

        $headerActionId = $request->get_header('idempotency-key') ?: $request->get_header('x-action-id');
        $actionId = $headerActionId ?: ($body['action_id'] ?? $body['idempotency_key'] ?? $request->get_param('action_id') ?? $request->get_param('idempotency_key') ?? '');
        if (!empty($actionId)) {
            $options['action_id'] = sanitize_text_field((string)$actionId);
        } else {
            // Generate deterministic fallback action_id if omitted
            $options['action_id'] = 'act_' . substr(hash('sha256', uniqid('rise_', true)), 0, 24);
        }

        $headerRev = $request->get_header('x-expected-revision');
        if ($headerRev !== null && $headerRev !== '') {
            $options['expected_revision'] = (int)$headerRev;
        } elseif (isset($body['expected_revision']) && $body['expected_revision'] !== null && $body['expected_revision'] !== '') {
            $options['expected_revision'] = (int)$body['expected_revision'];
        } elseif ($request->get_param('expected_revision') !== null && $request->get_param('expected_revision') !== '') {
            $options['expected_revision'] = (int)$request->get_param('expected_revision');
        }

        if (isset($body['is_fixture']) || $request->get_param('is_fixture')) {
            $options['is_fixture'] = (bool)($body['is_fixture'] ?? $request->get_param('is_fixture'));
        }

        return $options;
    }

    protected function buildMutationResponse(array $data, array $options, int $defaultStatus = 200): WP_REST_Response
    {
        $actionId = $options['action_id'] ?? '';
        $isReplay = !empty($data['idempotent_replay']);

        $receipt = null;
        if ($actionId !== '') {
            $receipt = [
                'action_id'   => $actionId,
                'status'      => $isReplay ? 'replayed' : 'applied',
                'occurred_at' => current_time('mysql'),
            ];
        }

        $res = [
            'status'            => 'success',
            'data'              => $data,
            'idempotent_replay' => $isReplay,
        ];
        if ($receipt !== null) {
            $res['action_receipt'] = $receipt;
        }

        return new WP_REST_Response($res, $isReplay ? 200 : $defaultStatus);
    }

    // =========================================================================
    // Web Routes
    // =========================================================================

    /**
     * Web: GET /dashboard/rise
     * Performance Home & Rehearsal Setup.
     */
    public function showHomeWeb($request = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rise'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read');
            $payload = $this->service->getHomePayload($currentUserId, $targetStudentId, $isParent);
        } catch (Throwable $e) {
            wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
            exit;
        }

        $scoresTbl = $GLOBALS['wpdb']->prefix . 'cnm_test_scores';
        $autItemsTbl = $GLOBALS['wpdb']->prefix . 'cnm_mock_autopsy_items';
        $latestScore = null;
        $slipSummary = null;
        $scoreTrend = [];

        try {
            $latestScore = $GLOBALS['wpdb']->get_row($GLOBALS['wpdb']->prepare(
                "SELECT score_obtained, max_marks, incorrect_count, unattempted_count FROM {$scoresTbl} WHERE student_id = %d ORDER BY attempt_date DESC, score_id DESC LIMIT 1",
                $targetStudentId
            ), ARRAY_A);

            $slipSummary = $GLOBALS['wpdb']->get_row($GLOBALS['wpdb']->prepare(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(marks_difference), 0) AS total_loss FROM {$autItemsTbl} WHERE student_id = %d AND (primary_cause LIKE %s OR primary_cause LIKE %s OR primary_cause LIKE %s)",
                $targetStudentId,
                '%calculation%', '%formula%', '%misread%'
            ), ARRAY_A);

            $scoreTrend = $GLOBALS['wpdb']->get_results($GLOBALS['wpdb']->prepare(
                "SELECT score_id, test_name_custom, attempt_date, score_obtained, max_marks FROM {$scoresTbl} WHERE student_id = %d AND max_marks > 0 ORDER BY attempt_date ASC, score_id ASC LIMIT 12",
                $targetStudentId
            ), ARRAY_A) ?: [];
        } catch (Throwable $e) {
            // Non-fatal
        }

        $innerContent = $this->view->render('rise/home', [
            'payload'                => $payload,
            'studentId'              => $targetStudentId,
            'is_parent_view'         => $isParent,
            'external_latest_score'  => $latestScore,
            'external_slip_summary'  => $slipSummary,
            'score_trend_rows'       => $scoreTrend,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Timed Exam Rehearsal',
            'breadcrumb'    => 'RISE / Timed Rehearsals',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web: GET /dashboard/rise/rehearsal/{uid}
     * Timed Examination Cockpit.
     */
    public function showCockpitWeb($params = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url($_SERVER['REQUEST_URI'] ?? '/dashboard/rise'));
            exit;
        }

        $uid = '';
        if (is_array($params) && !empty($params['uid'])) {
            $uid = (string)$params['uid'];
        } elseif (isset($_GET['uid'])) {
            $uid = (string)$_GET['uid'];
        } else {
            $uriParts = explode('/', trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/'));
            $uid = end($uriParts) ?: '';
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_cockpit');
            $rehearsal = $this->service->getRehearsal($uid, $targetStudentId, $isParent);
        } catch (Throwable $e) {
            $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
            if ($isParent || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
                wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
                exit;
            }
            if (function_exists('status_header')) {
                status_header(403);
            }
            $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
                ? cnm_render_pro_upgrade_gate_html([
                    'program'              => 'rise',
                    'subtool_title'        => 'RISE Timed Rehearsal Cockpit',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM RISE · Examination Cockpit',
                'breadcrumb'    => 'RISE / Examination Cockpit',
                'active_target' => 'rise_home',
                'context'       => 'rise',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        // If completed or expired, redirect to results
        if (in_array($rehearsal['status'], [RiseRehearsalRepository::STATUS_SUBMITTED, RiseRehearsalRepository::STATUS_EXPIRED], true)) {
            wp_safe_redirect(site_url('/dashboard/rise/rehearsal/' . urlencode($uid) . '/results'));
            exit;
        }

        $innerContent = $this->view->render('rise/cockpit', [
            'rehearsal'      => $rehearsal,
            'studentId'      => $targetStudentId,
            'is_parent_view' => $isParent,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Examination Cockpit',
            'breadcrumb'    => 'RISE / Examination Cockpit',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web: GET /dashboard/rise/rehearsal/{uid}/results
     * Submission Results & Debrief Workspace.
     */
    public function showResultsWeb($params = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url($_SERVER['REQUEST_URI'] ?? '/dashboard/rise'));
            exit;
        }

        $uid = '';
        if (is_array($params) && !empty($params['uid'])) {
            $uid = (string)$params['uid'];
        } elseif (isset($_GET['uid'])) {
            $uid = (string)$_GET['uid'];
        } else {
            $parts = explode('/', trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/'));
            // format: dashboard / rise / rehearsal / {uid} / results
            $rev = array_reverse($parts);
            $uid = $rev[1] ?? '';
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_cockpit');
            $rehearsal = $this->service->getRehearsal($uid, $targetStudentId, $isParent);
        } catch (Throwable $e) {
            $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
            if ($isParent || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
                wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
                exit;
            }
            if (function_exists('status_header')) {
                status_header(403);
            }
            $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
                ? cnm_render_pro_upgrade_gate_html([
                    'program'              => 'rise',
                    'subtool_title'        => 'RISE Rehearsal Results & Debrief',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM RISE · Rehearsal Results & Debrief',
                'breadcrumb'    => 'RISE / Results & Debrief',
                'active_target' => 'rise_home',
                'context'       => 'rise',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $cbtTimeAnalytics = (new \CNM\Dashboard\Services\Rise\CbtExamEngineService())->getStudentCbtTimeAnalytics($targetStudentId);

        $innerContent = $this->view->render('rise/results', [
            'rehearsal'          => $rehearsal,
            'studentId'          => $targetStudentId,
            'is_parent_view'     => $isParent,
            'cbt_time_analytics' => $cbtTimeAnalytics,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Rehearsal Results & Debrief',
            'breadcrumb'    => 'RISE / Results & Debrief',
            'active_target' => 'rise_home',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    // =========================================================================
    // REST API Endpoints (/wp-json/cnm-dashboard/v1/rise/*)
    // =========================================================================

    public function getHomeData(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $payload = $this->service->getHomePayload($currentUserId, $targetStudentId, $isParent);
            return new WP_REST_Response(['status' => 'success', 'data' => $payload], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function startRehearsal(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $body = (array)($request->get_json_params() ?: $request->get_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->startRehearsal($targetStudentId, $body, $options);
            $present = $this->service->getRepository()->present($result['rehearsal']);
            return $this->buildMutationResponse([
                'rehearsal'         => $present,
                'created'           => $result['created'] ?? false,
                'resumed'           => $result['resumed'] ?? false,
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
            ], $options, !empty($result['created']) ? 201 : 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getRehearsalState(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid = sanitize_text_field((string)$request->get_param('uid'));
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_cockpit');
            $data = $this->service->getRehearsal($uid, $targetStudentId, $isParent);
            return new WP_REST_Response(['status' => 'success', 'data' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function recordAnswer(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid = sanitize_text_field((string)$request->get_param('uid'));
        $body = (array)($request->get_json_params() ?: $request->get_params());
        $options = $this->extractMutationOptions($request, $body);

        $questionId = (int)($body['question_id'] ?? $request->get_param('question_id'));
        $choiceId = (string)($body['choice_id'] ?? $request->get_param('choice_id') ?? '');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->saveAnswer($targetStudentId, $uid, $questionId, $choiceId, $options);
            $present = $this->service->getRepository()->present($result['rehearsal']);
            return $this->buildMutationResponse([
                'rehearsal'         => $present,
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
            ], $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function toggleFlag(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid = sanitize_text_field((string)$request->get_param('uid'));
        $body = (array)($request->get_json_params() ?: $request->get_params());
        $options = $this->extractMutationOptions($request, $body);

        $questionId = (int)($body['question_id'] ?? $request->get_param('question_id'));
        $flagged = (bool)($body['flagged'] ?? $request->get_param('flagged') ?? true);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->toggleFlag($targetStudentId, $uid, $questionId, $flagged, $options);
            $present = $this->service->getRepository()->present($result['rehearsal']);
            return $this->buildMutationResponse([
                'rehearsal'         => $present,
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
            ], $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function submitRehearsal(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid = sanitize_text_field((string)$request->get_param('uid'));
        $body = (array)($request->get_json_params() ?: $request->get_params());
        $options = $this->extractMutationOptions($request, $body);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->submitRehearsal($targetStudentId, $uid, $options);
            $present = $this->service->getRepository()->present($result['rehearsal']);
            return $this->buildMutationResponse([
                'rehearsal'         => $present,
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
            ], $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function saveDebrief(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $uid = sanitize_text_field((string)$request->get_param('uid'));
        $body = (array)($request->get_json_params() ?: $request->get_params());
        $options = $this->extractMutationOptions($request, $body);

        $reflection = (array)($body['reflection'] ?? $body);

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write', 'rise_cockpit');
            $result = $this->service->saveDebrief($targetStudentId, $uid, $reflection, $options);
            $present = $this->service->getRepository()->present($result['rehearsal']);
            return $this->buildMutationResponse([
                'rehearsal'         => $present,
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
            ], $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getHistory(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read');
            $limit = max(1, min(50, (int)($request->get_param('limit') ?: 20)));
            $rows = $this->service->getRepository()->listForStudent($targetStudentId, $limit);
            $items = array_map(fn($r) => $this->service->getRepository()->present($r, $isParent), $rows);
            return new WP_REST_Response(['status' => 'success', 'data' => ['history' => $items]], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
