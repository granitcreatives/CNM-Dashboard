<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Rise;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Database\Rise\RiseExamPlanRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rise\RiseExamPlanService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for RISE Debrief Analytics, Pacing Strategy, Calm Protocols & Tactical Exam Plan (Slice 9).
 *
 * Web Routes:
 *  - GET /dashboard/rise/analytics   (Performance Debrief & Pacing Analytics)
 *  - GET /dashboard/rise/exam-plan   (Tactical Exam Plan, Calm Grounding & Planner Handoff)
 *  - GET /dashboard/rise/autopsy     (Rehearsal Autopsy & Synthesis)
 *
 * REST Endpoints (/wp-json/cnm-dashboard/v1/rise/*):
 *  - GET  /rise/analytics
 *  - GET  /rise/exam-plan
 *  - POST /rise/exam-plan/logistics
 *  - POST /rise/exam-plan/strategy
 *  - POST /rise/exam-plan/calm
 *  - POST /rise/exam-plan/recall
 *  - POST /rise/exam-plan/planner-handoff
 */
class RiseExamPlanController
{
    protected RiseExamPlanService $service;
    protected ?AuthorizationService $auth;
    protected View $view;

    public function __construct(
        ?RiseExamPlanService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->service = $service ?? new RiseExamPlanService(null, null, $this->auth);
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
            error_log('[RISE ExamPlan Error] ' . $e->getMessage());
        }

        $msg = $code === 500 ? 'An unexpected server error occurred in RISE.' : $e->getMessage();
        $slug = 'rise_error';
        if ($code === 503) {
            $slug = 'rise_unavailable';
        } elseif ($code === 409) {
            $slug = stripos($msg, 'stale') !== false ? 'stale_exam_plan' : 'replay_conflict';
        } elseif ($code === 403) {
            if (strpos($msg, 'expired') !== false || strpos($msg, 'trial') !== false) {
                $slug = 'trial_expired_upgrade_required';
            } else {
                $slug = strpos($msg, 'Parent') !== false ? 'parent_write_forbidden' : (strpos($msg, 'entitlement') !== false ? 'rise_entitlement_required' : 'access_denied');
            }
        } elseif ($code === 401) {
            $slug = 'authentication_required';
        } elseif ($code === 404) {
            $slug = 'exam_plan_not_found';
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
            $options['action_id'] = 'act_' . substr(hash('sha256', uniqid('rise_plan_', true)), 0, 24);
        }

        $headerRev = $request->get_header('x-expected-revision');
        if ($headerRev !== null && $headerRev !== '') {
            $options['expected_revision'] = (int)$headerRev;
        } elseif (isset($body['expected_revision']) && $body['expected_revision'] !== null && $body['expected_revision'] !== '') {
            $options['expected_revision'] = (int)$body['expected_revision'];
        } elseif ($request->get_param('expected_revision') !== null && $request->get_param('expected_revision') !== '') {
            $options['expected_revision'] = (int)$request->get_param('expected_revision');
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
     * Web: GET /dashboard/rise/analytics
     * Debrief Analytics with Explicit Denominators & Pacing Distributions.
     */
    public function showAnalyticsWeb($request = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rise/analytics'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_analytics');
            $payload = $this->service->getDebriefAnalytics($currentUserId, $targetStudentId, $isParent);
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
                    'subtool_title'        => 'RISE Performance Analytics',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM RISE · Performance Debrief & Analytics',
                'breadcrumb'    => 'RISE / Debrief Analytics',
                'active_target' => 'rise_analytics',
                'context'       => 'rise',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $scoresTbl = $GLOBALS['wpdb']->prefix . 'cnm_test_scores';
        $autItemsTbl = $GLOBALS['wpdb']->prefix . 'cnm_mock_autopsy_items';
        $externalScore = null;
        $slipCount = 0;
        $slipLoss = 0.0;
        $subjectMistakes = [];

        try {
            $externalScore = $GLOBALS['wpdb']->get_row($GLOBALS['wpdb']->prepare(
                "SELECT score_obtained, max_marks, incorrect_count, unattempted_count, physics_marks, chemistry_marks, math_bio_marks, time_taken_seconds FROM {$scoresTbl} WHERE student_id = %d ORDER BY attempt_date DESC, score_id DESC LIMIT 1",
                $targetStudentId
            ), ARRAY_A);

            $slipRow = $GLOBALS['wpdb']->get_row($GLOBALS['wpdb']->prepare(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(marks_difference), 0) AS total_loss FROM {$autItemsTbl} WHERE student_id = %d AND (primary_cause LIKE %s OR primary_cause LIKE %s OR primary_cause LIKE %s)",
                $targetStudentId,
                '%calculation%', '%formula%', '%misread%'
            ), ARRAY_A);
            if ($slipRow) {
                $slipCount = (int)$slipRow['cnt'];
                $slipLoss = (float)$slipRow['total_loss'];
            }

            $subjectMistakes = $GLOBALS['wpdb']->get_results($GLOBALS['wpdb']->prepare(
                "SELECT subject, COUNT(*) AS items, AVG(NULLIF(time_spent_seconds, 0)) AS avg_sec, SUM(marks_difference) AS loss FROM {$autItemsTbl} WHERE student_id = %d GROUP BY subject",
                $targetStudentId
            ), ARRAY_A) ?: [];
        } catch (Throwable $dbErr) {
            // Non-fatal
        }

        $cbtTimeAnalytics = (new \CNM\Dashboard\Services\Rise\CbtExamEngineService())->getStudentCbtTimeAnalytics($targetStudentId);

        $innerContent = $this->view->render('rise/analytics', [
            'payload'             => $payload,
            'studentId'           => $targetStudentId,
            'is_parent_view'      => $isParent,
            'external_test_score' => $externalScore,
            'slip_count'          => $slipCount,
            'slip_loss'           => $slipLoss,
            'subject_mistakes'    => $subjectMistakes,
            'cbt_time_analytics'  => $cbtTimeAnalytics,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Performance Debrief & Analytics',
            'breadcrumb'    => 'RISE / Debrief Analytics',
            'active_target' => 'rise_analytics',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web: GET /dashboard/rise/exam-plan
     * Tactical Exam Plan, Pacing Strategy, Non-Clinical Calm Routine, Recall & Planner Handoff.
     */
    public function showExamPlanWeb($request = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rise/exam-plan'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');
        $targetExamMeta = (string) get_user_meta($targetStudentId, 'cnm_target_exam', true);
        $defaultExam = (stripos($targetExamMeta, 'NEET') !== false) ? 'NEET' : 'JEE';
        $examType = isset($_GET['exam_type']) ? sanitize_text_field((string)$_GET['exam_type']) : $defaultExam;

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_exam_plan_preview');
            $payload = $this->service->getExamPlanPayload($currentUserId, $targetStudentId, $examType, $isParent);
            try {
                $analyticsPayload = $this->service->getDebriefAnalytics($currentUserId, $targetStudentId, $isParent);
            } catch (Throwable $ae) {
                $analyticsPayload = ['analytics' => []];
            }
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
                    'subtool_title'        => 'RISE Exam-Day Tactical Plan',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM RISE · Exam-Day Tactical Plan',
                'breadcrumb'    => 'RISE / Exam Plan',
                'active_target' => 'rise_plan',
                'context'       => 'rise',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $innerContent = $this->view->render('rise/exam-plan', [
            'payload'          => $payload,
            'analyticsPayload' => $analyticsPayload,
            'studentId'        => $targetStudentId,
            'is_parent_view'   => $isParent,
            'examType'         => $examType,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Exam-Day Tactical Plan',
            'breadcrumb'    => 'RISE / Exam Plan',
            'active_target' => 'rise_plan',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web: GET /dashboard/rise/autopsy
     * Rehearsal Autopsy & Error Synthesis linked with REFOCUS patterns.
     */
    public function showAutopsyWeb($request = []): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rise/autopsy'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);
        $user = get_userdata($currentUserId);
        $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

        try {
            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_autopsy');
            $analyticsPayload = $this->service->getDebriefAnalytics($currentUserId, $targetStudentId, $isParent);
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
                    'subtool_title'        => 'RISE Rehearsal Autopsy & Synthesis',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => 'CNM RISE · Rehearsal Autopsy & Synthesis',
                'breadcrumb'    => 'RISE / Autopsy',
                'active_target' => 'rise_autopsy',
                'context'       => 'rise',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $autItemsTbl = $GLOBALS['wpdb']->prefix . 'cnm_mock_autopsy_items';
        $causeRows = [];
        try {
            $causeRows = $GLOBALS['wpdb']->get_results($GLOBALS['wpdb']->prepare(
                "SELECT primary_cause, COUNT(*) AS cnt, COALESCE(SUM(marks_difference), 0) AS loss FROM {$autItemsTbl} WHERE student_id = %d GROUP BY primary_cause",
                $targetStudentId
            ), ARRAY_A) ?: [];
        } catch (Throwable $dbErr) {
            // Non-fatal
        }

        $innerContent = $this->view->render('rise/autopsy', [
            'analyticsPayload' => $analyticsPayload,
            'studentId'        => $targetStudentId,
            'is_parent_view'   => $isParent,
            'cause_breakdown'  => $causeRows,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM RISE · Rehearsal Autopsy & Synthesis',
            'breadcrumb'    => 'RISE / Autopsy',
            'active_target' => 'rise_autopsy',
            'context'       => 'rise',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    // =========================================================================
    // REST API Endpoints
    // =========================================================================

    /**
     * GET /wp-json/cnm-dashboard/v1/rise/analytics
     */
    public function getAnalytics(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $user = get_userdata($currentUserId);
            $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_analytics');
            $data = $this->service->getDebriefAnalytics($currentUserId, $targetStudentId, $isParent);

            return new WP_REST_Response([
                'status' => 'success',
                'data'   => $data,
            ], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/rise/exam-plan
     */
    public function getExamPlan(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $user = get_userdata($currentUserId);
            $isParent = $user && in_array('parent', (array)$user->roles, true) && !user_can($currentUserId, 'manage_options');

            $targetExamMeta = (string) get_user_meta($targetStudentId, 'cnm_target_exam', true);
            $defaultExam = (stripos($targetExamMeta, 'NEET') !== false) ? 'NEET' : 'JEE';
            $examType = sanitize_text_field((string)($request->get_param('exam_type') ?: $defaultExam));

            $this->service->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_exam_plan_preview');
            $data = $this->service->getExamPlanPayload($currentUserId, $targetStudentId, $examType, $isParent);

            return new WP_REST_Response([
                'status' => 'success',
                'data'   => $data,
            ], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/logistics
     */
    public function saveLogistics(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? 'JEE'));
            $checklist = $body['checklist'] ?? $body['logistics_checklist'] ?? $request->get_param('checklist') ?? null;
            if (!is_array($checklist)) {
                throw new InvalidArgumentException('Checklist array is required.');
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->saveLogistics($targetStudentId, $examType, $checklist, $options);

            // Also support optional three_round_budget, guardrails, and readiness_checklist if provided
            if (isset($body['three_round_budget']) || isset($body['guardrails']) || isset($body['readiness_checklist'])) {
                $tacticalData = [];
                if (isset($body['three_round_budget'])) {
                    $tacticalData['three_round_budget'] = (array) $body['three_round_budget'];
                }
                if (isset($body['guardrails'])) {
                    $tacticalData['guardrails'] = (array) $body['guardrails'];
                }
                if (isset($body['readiness_checklist'])) {
                    $tacticalData['readiness_checklist'] = (array) $body['readiness_checklist'];
                }
                $tacticalOptions = $options;
                $tacticalOptions['action_id'] = ($options['action_id'] ?? 'act_tactical') . '_tactical';
                $result = $this->service->saveTacticalState($targetStudentId, $examType, $tacticalData, $tacticalOptions);
            }

            return $this->buildMutationResponse($result, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/tactical-state
     * Persist 3-Round Paper Time Allocator, Negative-Marking Guardrails & Readiness Checklist.
     */
    public function saveTacticalState(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $targetExamMeta = (string) get_user_meta($targetStudentId, 'cnm_target_exam', true);
            $defaultExam = (stripos($targetExamMeta, 'NEET') !== false) ? 'NEET' : 'JEE';
            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? $defaultExam));

            $tacticalData = [];
            if (isset($body['three_round_budget'])) {
                $tacticalData['three_round_budget'] = (array) $body['three_round_budget'];
            }
            if (isset($body['guardrails'])) {
                $tacticalData['guardrails'] = (array) $body['guardrails'];
            }
            if (isset($body['readiness_checklist'])) {
                $tacticalData['readiness_checklist'] = (array) $body['readiness_checklist'];
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->saveTacticalState($targetStudentId, $examType, $tacticalData, $options);

            return $this->buildMutationResponse($result, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/strategy
     */
    public function saveSectionStrategy(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? 'JEE'));
            $strategy = $body['strategy'] ?? $body['section_strategy'] ?? $request->get_param('strategy') ?? null;
            if (!is_array($strategy)) {
                throw new InvalidArgumentException('Strategy array is required.');
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->saveSectionStrategy($targetStudentId, $examType, $strategy, $options);

            return $this->buildMutationResponse($result, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/calm
     */
    public function saveCalmProtocol(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? 'JEE'));
            $calm = $body['calm'] ?? $body['calm_protocol'] ?? $request->get_param('calm') ?? null;
            if (!is_array($calm)) {
                throw new InvalidArgumentException('Calm protocol payload is required.');
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->saveCalmProtocol($targetStudentId, $examType, $calm, $options);

            return $this->buildMutationResponse($result, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/recall
     */
    public function saveRecallExercises(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? 'JEE'));
            $exercises = $body['exercises'] ?? $body['recall_exercises'] ?? $request->get_param('exercises') ?? null;
            if (!is_array($exercises)) {
                throw new InvalidArgumentException('Recall exercises array is required.');
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->saveRecallExercises($targetStudentId, $examType, $exercises, $options);

            return $this->buildMutationResponse($result, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/rise/exam-plan/planner-handoff
     */
    public function handoffToPlanner(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $currentUserId = get_current_user_id();
            $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
            $this->service->assertAccess($currentUserId, $targetStudentId, 'write');

            $json = $request->get_json_params();
            $params = $request->get_params();
            $body = is_array($json) && !empty($json) ? $json : $params;

            $examType = sanitize_text_field((string)($body['exam_type'] ?? $request->get_param('exam_type') ?? 'JEE'));
            $task = $body['task'] ?? $body['planner_task'] ?? $request->get_param('task') ?? null;
            if (!is_array($task)) {
                throw new InvalidArgumentException('Planner task payload is required.');
            }

            $options = $this->extractMutationOptions($request, $body);
            $result = $this->service->handoffToPlanner($targetStudentId, $examType, $task, $options);

            return $this->buildMutationResponse($result, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
