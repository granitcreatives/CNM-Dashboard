<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService;
use CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessAggregator;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * REST and Web controller handling Weakness Radar analytics routing.
 */
class WeaknessController {
    protected WeaknessService $service;
    protected WeaknessAggregator $aggregator;
    protected View $view;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param WeaknessService    $service
     * @param WeaknessAggregator $aggregator
     * @param View               $view
     * @param AuthorizationService $authz
     */
    public function __construct(
        WeaknessService $service,
        WeaknessAggregator $aggregator,
        View $view,
        AuthorizationService $authz
    ) {
        $this->service = $service;
        $this->aggregator = $aggregator;
        $this->view = $view;
        $this->authz = $authz;
    }

    /**
     * REST GET API: Get student weaknesses list.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getWeaknesses(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $filters = array_filter([
            'status' => $request->get_param('status'),
            'subject_id' => $request->get_param('subject_id'),
        ]);

        $weaknesses = $this->service->getStudentWeaknesses($studentId, $filters);
        $data = array_map(fn($dto) => $dto->toArray(), $weaknesses);

        return new WP_REST_Response(['weaknesses' => $data], 200);
    }

    /**
     * REST GET API: Get student weaknesses summary stats.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getSummary(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $summary = $this->aggregator->aggregate($studentId);
        return new WP_REST_Response($summary->toArray(), 200);
    }

    /**
     * Web Page Route: View list of weaknesses.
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

        $weaknesses = $this->service->getStudentWeaknesses($studentId);
        $summary = $this->aggregator->aggregate($studentId);

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('weakness-radar/overview', [
                'title' => 'Weakness Radar - CNM Student OS',
                'weaknesses' => $weaknesses,
                'summary' => $summary,
                'student_id' => $studentId,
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
     * Web Page Route: View details of a specific weakness sub-topic.
     *
     * @param array $params
     * @return void
     */
    public function renderDetailPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        $subTopicId = isset($params['id']) ? (int) $params['id'] : 0;
        $studentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            wp_die('Unauthorized access.', 'Forbidden', ['response' => 403]);
        }

        $weakness = $this->service->getWeaknessDetail($studentId, $subTopicId);
        if (!$weakness) {
            wp_die('Weakness node record not found.', 'Not Found', ['response' => 404]);
        }

        $attempts = $this->service->getWeaknessAttemptsList($studentId, $subTopicId);

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('weakness-radar/details', [
                'title' => 'Weakness Gap Analysis - CNM Student OS',
                'weakness' => $weakness,
                'attempts' => $attempts,
                'student_id' => $studentId,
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
     * Check if user is authorized to perform action on student's behalf.
     *
     * @param int $userId
     * @param int $studentId
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId): bool {
        // Administrators have full access
        if ($this->authz->hasRole('administrator')) {
            return true;
        }

        // Students can always read/write their own records
        if ($userId === $studentId && $this->authz->hasRole('student')) {
            return true;
        }

        // Parents have read-only access if mapped
        if ($this->authz->hasRole('parent')) {
            return $this->isParentOf($userId, $studentId);
        }

        return false;
    }

    /**
     * Verify mapping lookups.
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
