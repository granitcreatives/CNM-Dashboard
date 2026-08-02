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
            'success_msg' => isset($_GET['success_msg']) ? sanitize_text_field($_GET['success_msg']) : '',
            'error_msg' => isset($_GET['error_msg']) ? sanitize_text_field($_GET['error_msg']) : '',
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * POST /admin/switch
     */
    public function switchStudent(): void {
        if (!isset($_POST['cnm_admin_switch_nonce']) || !wp_verify_nonce($_POST['cnm_admin_switch_nonce'], 'cnm_admin_switch_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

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

    /**
     * POST /admin/create-student
     */
    public function createStudent(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!isset($_POST['cnm_admin_create_student_nonce']) || !wp_verify_nonce($_POST['cnm_admin_create_student_nonce'], 'cnm_admin_create_student_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        $access_level = isset($_POST['access_level']) ? sanitize_text_field($_POST['access_level']) : 'rise';

        if (empty($name) || empty($email) || empty($password)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Name, email and password are required fields.')));
            exit;
        }

        if (strlen($name) < 2 || strlen($name) > 100) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name must be between 2 and 100 characters.')));
            exit;
        }

        if (!preg_match('/^[a-zA-Z\s\-\'\.]+$/', $name)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.')));
            exit;
        }

        if (!is_email($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Please enter a valid email address.')));
            exit;
        }

        if (email_exists($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('User with this email already exists.')));
            exit;
        }

        if (strlen($password) < 8) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Password must be at least 8 characters long.')));
            exit;
        }

        $username = sanitize_user(current(explode('@', $email)));
        if (username_exists($username)) {
            $username = $username . '_' . wp_rand(10, 99);
        }

        $userId = wp_insert_user([
            'user_login' => $username,
            'user_email' => $email,
            'display_name' => $name,
            'user_pass' => $password,
            'role' => 'student'
        ]);

        if (is_wp_error($userId)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode($userId->get_error_message())));
            exit;
        }

        // Assign product access
        update_user_meta($userId, 'cnm_access_rise', ($access_level === 'rise' || $access_level === 'full') ? 1 : 0);
        update_user_meta($userId, 'cnm_access_rewire', ($access_level === 'rewire' || $access_level === 'full') ? 1 : 0);
        update_user_meta($userId, 'cnm_access_refocus', ($access_level === 'refocus' || $access_level === 'full') ? 1 : 0);
        update_user_meta($userId, 'cnm_access_full_cnm', ($access_level === 'full') ? 1 : 0);

        wp_redirect(home_url('/admin?success_msg=' . urlencode("Student account for {$name} successfully provisioned!")));
        exit;
    }

    /**
     * POST /admin/permissions
     */
    public function updatePermissions(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!isset($_POST['cnm_admin_permissions_nonce']) || !wp_verify_nonce($_POST['cnm_admin_permissions_nonce'], 'cnm_admin_permissions_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
        if ($studentId <= 0) {
            wp_redirect(home_url('/admin'));
            exit;
        }

        // Toggle account status (active/disabled)
        $disabled = isset($_POST['account_disabled']) ? 1 : 0;
        update_user_meta($studentId, 'cnm_account_disabled', $disabled);

        // Update product permissions
        $rise = isset($_POST['access_rise']) ? 1 : 0;
        $rewire = isset($_POST['access_rewire']) ? 1 : 0;
        $refocus = isset($_POST['access_refocus']) ? 1 : 0;
        $full = isset($_POST['access_full_cnm']) ? 1 : 0;

        // If Full CNM is enabled, individual products are auto-provisioned
        if ($full) {
            $rise = 1;
            $rewire = 1;
            $refocus = 1;
        }

        update_user_meta($studentId, 'cnm_access_rise', $rise);
        update_user_meta($studentId, 'cnm_access_rewire', $rewire);
        update_user_meta($studentId, 'cnm_access_refocus', $refocus);
        update_user_meta($studentId, 'cnm_access_full_cnm', $full);

        // Manually reset password if field is populated
        $new_password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if (!empty($new_password)) {
            wp_set_password($new_password, $studentId);
        }

        wp_redirect(home_url('/admin?success_msg=' . urlencode('Student permissions and details successfully updated!')));
        exit;
    }
}

