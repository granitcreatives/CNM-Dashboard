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

        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_body_params();
        }

        // Validate basic fields
        $required = ['subject_id', 'duration_seconds', 'self_rating'];
        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $dto = $this->service->saveSession($studentId, $params);
            
            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            return new WP_REST_Response($dto->toArray(), 201);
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
}
