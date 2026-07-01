<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;

/**
 * Controller managing administrative switcher dashboards, mappings review, and search actions.
 */
class AdminController {
    protected View $view;
    protected AssetManager $assets;

    /**
     * Constructor.
     */
    public function __construct(View $view, AssetManager $assets) {
        $this->view = $view;
        $this->assets = $assets;
    }

    /**
     * GET /admin
     */
    public function index(): void {
        global $wpdb;

        // Fetch students
        $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
        $query_args = ['role' => 'student', 'number' => 50];
        if (!empty($search)) {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = ['user_login', 'user_nicename', 'user_email', 'display_name'];
        }
        $students = get_users($query_args);

        // Fetch parent-student mappings
        $table_mappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mappings = $wpdb->get_results(
            "SELECT m.*, u_parent.display_name as parent_name, u_student.display_name as student_name 
             FROM {$table_mappings} m
             JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
             JOIN {$wpdb->users} u_student ON m.student_id = u_student.ID
             ORDER BY m.created_at DESC LIMIT 50"
        );

        // Check if currently switched
        $switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
        $switchedStudentName = '';
        if ($switchedStudentId) {
            $switchedUser = get_userdata($switchedStudentId);
            $switchedStudentName = $switchedUser ? $switchedUser->display_name : '';
        }

        echo $this->view->render('admin/admin-dashboard', [
            'title' => 'Student OS - Administration Portal',
            'students' => $students,
            'mappings' => $mappings,
            'search' => $search,
            'switchedStudentId' => $switchedStudentId,
            'switchedStudentName' => $switchedStudentName,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * POST /admin/switch
     */
    public function switchStudent(): void {
        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;

        if ($studentId > 0) {
            $student = get_userdata($studentId);
            if ($student && in_array('student', $student->roles, true)) {
                // Set auth cookie for 4 hours
                setcookie('cnm_admin_switched_student_id', $studentId, time() + 3600 * 4, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '');
                wp_redirect(home_url('/dashboard'));
                exit;
            }
        }

        // Switch back/clear switched cookie
        setcookie('cnm_admin_switched_student_id', '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '');
        wp_redirect(home_url('/admin'));
        exit;
    }
}
