<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\DashboardService;

/**
 * Dashboard Entry Controller
 * 
 * Manages loading the Student and Parent standalone layouts.
 */
class DashboardController {
    /**
     * The View Renderer.
     *
     * @var View
     */
    protected View $view;

    /**
     * The Authentication Manager.
     *
     * @var AuthenticationManager
     */
    protected AuthenticationManager $auth;

    /**
     * The Authorization Service.
     *
     * @var AuthorizationService
     */
    protected AuthorizationService $authz;

    /**
     * The Dashboard Service.
     *
     * @var DashboardService
     */
    protected DashboardService $dashboard;

    /**
     * Constructor.
     *
     * @param View                  $view
     * @param AuthenticationManager $auth
     * @param AuthorizationService  $authz
     * @param DashboardService      $dashboard
     */
    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardService $dashboard
    ) {
        $this->view = $view;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->dashboard = $dashboard;
    }

    /**
     * Render the student dashboard.
     *
     * @param array $params
     * @return void
     */
    public function studentIndex(array $params = []): void {
        $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user = $this->auth->user();
        $userName = $user ? $user->display_name : 'Student';
        $userId = $user ? $user->ID : 0;

        // Retrieve DTO View Model
        $dto = $this->dashboard->getStudentDashboardDTO($userId, $userName, 'Student Member');

        echo $this->view->render('dashboard/student-shell', [
            'title' => 'CNM Student OS',
            'dto' => $dto,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url' => $assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Render the parent dashboard.
     *
     * @param array $params
     * @return void
     */
    public function parentIndex(array $params = []): void {
        $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user = $this->auth->user();
        $parentId = $user ? $user->ID : 0;

        // 1. Resolve studentId from monitoring code
        $studentId = 0;
        $monitoringCode = isset($_GET['monitoring_code']) ? sanitize_text_field($_GET['monitoring_code']) : '';
        if ($monitoringCode && preg_match('/^CNM-(\d+)-SHARE$/', $monitoringCode, $matches)) {
            $studentId = (int) $matches[1];
        }

        // 2. If no valid monitoring code, try to find first mapped student
        global $wpdb;
        if (!$studentId && $parentId) {
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $studentId = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT student_id FROM {$table} WHERE parent_id = %d LIMIT 1",
                $parentId
            ));
        }

        // 3. Verify relationship
        if ($studentId) {
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $mapping = $wpdb->get_row($wpdb->prepare(
                "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                $parentId,
                $studentId
            ));
            if (!$mapping && !$this->authz->hasRole('administrator')) {
                wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
            }
        } else {
            wp_die('No student associated with this parent account.', 'Forbidden', ['response' => 403]);
        }

        // 4. Retrieve student display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : 'Student';

        // 5. Retrieve DTO View Model for Parent Layout using resolved student ID and name
        $dto = $this->dashboard->getStudentDashboardDTO($studentId, $studentName, 'Parent Sponsor');

        echo $this->view->render('dashboard/parent-shell', [
            'title' => 'CNM Parent OS',
            'dto' => $dto,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url' => $assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }
}
