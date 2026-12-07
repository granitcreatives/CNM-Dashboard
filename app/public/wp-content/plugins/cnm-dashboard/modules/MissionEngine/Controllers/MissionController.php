<?php
namespace CNM\Dashboard\Modules\MissionEngine\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionService;
use CNM\Dashboard\Modules\MissionEngine\Services\MissionAggregator;
use CNM\Dashboard\Modules\MissionEngine\DTOs\MissionSummaryDTO;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * Controller class coordinating routing and HTML page rendering.
 */
class MissionController {
    protected MissionService $service;
    protected MissionAggregator $aggregator;
    protected View $view;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param MissionService     $service
     * @param MissionAggregator  $aggregator
     * @param View               $view
     * @param AuthorizationService $authz
     */
    public function __construct(
        MissionService $service,
        MissionAggregator $aggregator,
        View $view,
        AuthorizationService $authz
    ) {
        $this->service = $service;
        $this->aggregator = $aggregator;
        $this->view = $view;
        $this->authz = $authz;
    }

    /**
     * REST GET API: Get daily missions checklist summary.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getMissions(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'GET')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $date = $request->get_param('date') ?: date('Y-m-d');
        $force = (bool) $request->get_param('force');

        try {
            $missions = $this->service->getDailyMissions($studentId, $date, $force);
            $progress = $this->aggregator->calculateProgress($missions);
            $summary = new MissionSummaryDTO($missions, $progress);
            return new WP_REST_Response($summary->toArray(), 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Start a mission.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function startMission(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'POST')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $slot = (int) $request->get_param('slot');
        $date = $request->get_param('date') ?: date('Y-m-d');

        try {
            $dto = $this->service->startMission($studentId, $slot, $date);
            return new WP_REST_Response($dto->toArray(), 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Complete a mission slot.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function completeMission(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'POST')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $slot = (int) $request->get_param('slot');
        $date = $request->get_param('date') ?: date('Y-m-d');

        try {
            $dto = $this->service->completeMission($studentId, $slot, $date);
            return new WP_REST_Response($dto->toArray(), 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Generate bonus set of missions.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function generateBonusSet(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'POST')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $date = $request->get_param('date') ?: date('Y-m-d');

        try {
            $missions = $this->service->generateBonusSet($studentId, $date);
            $progress = $this->aggregator->calculateProgress($missions);
            $summary = new MissionSummaryDTO($missions, $progress);
            return new WP_REST_Response($summary->toArray(), 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Web Page Route: Render checklist overview page.
     *
     * @param array $params
     * @return void
     */
    public function renderOverviewPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        $studentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            wp_die('Unauthorized access.', 'Forbidden', ['response' => 403]);
        }

        $date = isset($_GET['date']) ? sanitize_text_field($_GET['date']) : date('Y-m-d');
        $force = isset($_GET['force']);

        try {
            $missions = $this->service->getDailyMissions($studentId, $date, $force);
            $progress = $this->aggregator->calculateProgress($missions);

            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('mission-engine/overview', [
                'title' => 'Daily Checklist - CNM Student OS',
                'missions' => $missions,
                'progress' => $progress,
                'student_id' => $studentId,
                'date' => $date,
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
     * Web Page Route: Render single task detail page.
     *
     * @param array $params
     * @return void
     */
    public function renderDetailPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        $slot = isset($params['id']) ? (int) $params['id'] : 0;
        $studentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            wp_die('Unauthorized access.', 'Forbidden', ['response' => 403]);
        }

        $date = isset($_GET['date']) ? sanitize_text_field($_GET['date']) : date('Y-m-d');

        try {
            $missions = $this->service->getDailyMissions($studentId, $date);
            $target = null;
            foreach ($missions as $m) {
                if ($m->missionSlot === $slot) {
                    $target = $m;
                    break;
                }
            }

            if (!$target) {
                wp_die('Mission slot not generated for today.', 'Not Found', ['response' => 404]);
            }

            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('mission-engine/details', [
                'title' => 'Mission Task Details - CNM Student OS',
                'mission' => $target,
                'student_id' => $studentId,
                'date' => $date,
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
     * Access validations rules.
     *
     * Explicitly denies non-GET writes for linked parents/observers (allowing only
     * the owning student or an administrator to mutate mission state).
     *
     * @param int         $userId
     * @param int         $studentId
     * @param string|null $httpMethod
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId, ?string $httpMethod = null): bool {
        if ($userId <= 0 || $studentId <= 0) {
            return false;
        }
        if ($this->authz->hasRole('administrator') || (function_exists('current_user_can') && current_user_can('manage_options'))) {
            return true;
        }

        $method = strtoupper($httpMethod ?: (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $isWrite = ($method !== 'GET' && $method !== 'HEAD');

        if ($this->authz->hasRole('parent')) {
            if ($isWrite || $userId === $studentId) {
                return false;
            }
            return $this->isParentOf($userId, $studentId);
        }

        if ($userId === $studentId && $this->authz->hasRole('student')) {
            return true;
        }
        return false;
    }

    /**
     * Parent mapping validation.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    protected function isParentOf(int $parentId, int $studentId): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
    }
}
