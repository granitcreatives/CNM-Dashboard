<?php
namespace CNM\Dashboard\Modules\Refocus\Controllers;

use CNM\Dashboard\Modules\Refocus\Services\FocusSessionService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * Controller managing web page views and REST endpoints for study sessions.
 */
class FocusSessionController {
    protected FocusSessionService $service;
    protected View $view;
    protected AuthorizationService $auth;

    /**
     * Constructor.
     *
     * @param FocusSessionService  $service
     * @param View                 $view
     * @param AuthorizationService $auth
     */
    public function __construct(FocusSessionService $service, View $view, AuthorizationService $auth) {
        $this->service = $service;
        $this->view = $view;
        $this->auth = $auth;
    }

    /**
     * Helper to verify access.
     */
    protected function checkAccess(int $currentUserId, int $targetUserId, string $action = 'read'): bool {
        if ($currentUserId === $targetUserId) {
            return $this->auth->hasRole('student');
        }
        return $this->auth->hasRole('administrator');
    }

    /**
     * POST REST API: Save a completed focus session.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function saveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        if (!$this->checkAccess($studentId, $studentId, 'write')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();

        // Validate basic fields
        $required = ['subject_id', 'duration_seconds', 'self_rating'];
        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            $sourceId = 'focus_' . time() . '_' . rand(100, 999);

            $result = $runtime->complete($studentId, 'focus_block', 'active', $params, 0, $sourceId);
            
            if (!$result['success']) {
                return new WP_REST_Response(['error' => $result['error'] ?? 'Complete operation failed.'], 500);
            }

            return new WP_REST_Response($result, 201);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * GET REST API: Get student session logs history.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getHistory(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        if (!$this->checkAccess($studentId, $studentId, 'read')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
        $history = $this->service->getStudentHistory($studentId, $limit);
        
        $data = [];
        foreach ($history as $session) {
            $data[] = $session->toArray();
        }

        return new WP_REST_Response($data, 200);
    }

    /**
     * Web Page Route: Render the Pomodoro study timer workspace page.
     *
     * @return void
     */
    public function renderTimerPage(): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        if (!$this->checkAccess($userId, $userId, 'write')) {
            wp_die('Only students can access the Refocus Timer workspace.', 'Forbidden', ['response' => 403]);
        }

        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $allowed = cnm_get_allowed_subjects($userId);
        $subjects = array_filter($subjects, function($s) use ($allowed) {
            return in_array($s->subject_name, $allowed);
        });
        $topics = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $subTopics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        // Fetch Dashboard DTO for App Shell integration
        $aggregator = cnm_app(DashboardAggregatorService::class);
        $dto = $aggregator->getDashboardData($userId);
        $studentUser = get_userdata($userId);
        $dto->userName = $studentUser ? $studentUser->display_name : 'Student';
        $dto->userRoleLabel = 'Student Member';

        // Fetch Focus Insights analytics & metrics
        $insights = $this->service->getFocusInsights($userId);

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('refocus/timer', [
                'title' => 'REFOCUS Timer - CNM Student OS',
                'subjects' => $subjects,
                'topics' => $topics,
                'sub_topics' => $subTopics,
                'student_id' => $userId,
                'dto' => $dto,
                'insights' => $insights,
                'app_css_url' => $assetsUrl . '/css/app.css',
                'app_js_url' => $assetsUrl . '/js/app.js',
                'version' => '1.0.0',
            ], 'layouts/dashboard');
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    /**
     * POST REST API: Edit a completed focus session notes and self rating.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function editSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $sessionId = isset($params['session_id']) ? (int) $params['session_id'] : 0;

        if (!$sessionId) {
            return new WP_REST_Response(['error' => 'Missing session_id.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_focus_sessions';
        $session = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE session_id = %d", $sessionId));
        if (!$session) {
            return new WP_REST_Response(['error' => 'Session not found.'], 404);
        }

        if (!$this->checkAccess($studentId, (int) $session->student_id, 'write')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $notes = isset($params['notes']) ? sanitize_textarea_field($params['notes']) : $session->notes;
        $selfRating = isset($params['self_rating']) ? (int) $params['self_rating'] : (int) $session->self_rating;

        if ($selfRating < 1 || $selfRating > 5) {
            return new WP_REST_Response(['error' => 'Self rating must be between 1 and 5.'], 400);
        }

        $wpdb->update(
            $table,
            [
                'notes' => $notes,
                'self_rating' => $selfRating
            ],
            ['session_id' => $sessionId],
            ['%s', '%d'],
            ['%d']
        );

        $targetStudentId = (int) $session->student_id;
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$targetStudentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($targetStudentId);
        }

        return new WP_REST_Response(['success' => true, 'message' => 'Session updated successfully.'], 200);
    }

    /**
     * POST REST API: Soft delete a focus session.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function deleteSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $sessionId = isset($params['session_id']) ? (int) $params['session_id'] : 0;

        if (!$sessionId) {
            return new WP_REST_Response(['error' => 'Missing session_id.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_focus_sessions';
        $session = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE session_id = %d", $sessionId));
        if (!$session) {
            return new WP_REST_Response(['error' => 'Session not found.'], 404);
        }

        if (!$this->checkAccess($studentId, (int) $session->student_id, 'write')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $targetStudentId = (int) $session->student_id;
        $deleted = get_user_meta($targetStudentId, '_cnm_deleted_focus_sessions', true) ?: [];
        if (!in_array($sessionId, $deleted, true)) {
            $deleted[] = $sessionId;
            update_user_meta($targetStudentId, '_cnm_deleted_focus_sessions', $deleted);
        }

        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$targetStudentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($targetStudentId);
        }

        return new WP_REST_Response(['success' => true, 'message' => 'Session soft-deleted successfully.'], 200);
    }

    /**
     * POST REST API: Sync active focus session state for recovery.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function syncActiveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        if (empty($params)) {
            return new WP_REST_Response(['error' => 'Missing body payload.'], 400);
        }

        $required = ['subject_id', 'target_duration', 'remaining_seconds', 'actual_duration', 'pause_count', 'distraction_count', 'session_state'];
        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        $state = [
            'subject_id' => (int) $params['subject_id'],
            'topic_id' => (int) ($params['topic_id'] ?? 0),
            'sub_topic_id' => (int) ($params['sub_topic_id'] ?? 0),
            'target_duration' => (int) $params['target_duration'],
            'remaining_seconds' => (int) $params['remaining_seconds'],
            'actual_duration' => (int) $params['actual_duration'],
            'pause_count' => (int) $params['pause_count'],
            'distraction_count' => (int) $params['distraction_count'],
            'session_state' => sanitize_text_field($params['session_state']),
            'notes' => isset($params['notes']) ? sanitize_textarea_field($params['notes']) : null,
            'is_break_phase' => isset($params['is_break_phase']) ? (int) (!empty($params['is_break_phase'])) : 0,
            'tab_switch_count' => isset($params['tab_switch_count']) ? (int) $params['tab_switch_count'] : 0,
            'window_blur_count' => isset($params['window_blur_count']) ? (int) $params['window_blur_count'] : 0,
            'total_pause_duration' => isset($params['total_pause_duration']) ? (int) $params['total_pause_duration'] : 0,
        ];

        // Sync old active recovery state to maintain templates compatibility
        $this->service->saveActiveState($studentId, $state);

        try {
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            $target = (int) $state['target_duration'];
            $remaining = (int) $state['remaining_seconds'];
            $progress = $target > 0 ? (float) ((1.0 - ($remaining / $target)) * 100.0) : 0.0;

            $result = $runtime->autosave($studentId, 'focus_block', 'active', $state, $progress);
            return new WP_REST_Response($result, 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * GET REST API: Retrieve active focus session recovery state.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getActiveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        try {
            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            $state = $runtime->loadState($studentId, 'focus_block', 'active');
            if ($state && isset($state->found) && $state->found) {
                return new WP_REST_Response((array) $state->data, 200);
            }
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }

        return new WP_REST_Response(null, 204);
    }

    /**
     * DELETE REST API: Clear/discard active focus session state.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function clearActiveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        try {
            $this->service->deleteActiveState($studentId);

            $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
            $result = $runtime->cancel($studentId, 'focus_block', 'active');
            return new WP_REST_Response(['success' => $result['success']], 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }
}
