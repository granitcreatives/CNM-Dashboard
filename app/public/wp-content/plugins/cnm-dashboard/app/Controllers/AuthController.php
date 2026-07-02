<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Controller managing custom Login, Registration, Forgot Password, and Logout actions.
 */
class AuthController {
    protected View $view;
    protected AssetManager $assets;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     */
    public function __construct(View $view, AssetManager $assets, AuthenticationManager $auth, AuthorizationService $authz) {
        $this->view = $view;
        $this->assets = $assets;
        $this->auth = $auth;
        $this->authz = $authz;
    }

    /**
     * GET/POST /login
     */
    public function login(): void {
        $error = '';
        $success = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = isset($_POST['log']) ? sanitize_text_field($_POST['log']) : '';
            $password = isset($_POST['pwd']) ? $_POST['pwd'] : '';
            $remember = isset($_POST['rememberme']) ? true : false;

            if (empty($username) || empty($password)) {
                $error = 'Username/Email and Password are required fields.';
            } else {
                $creds = [
                    'user_login'    => $username,
                    'user_password' => $password,
                    'remember'      => $remember
                ];

                $user = wp_signon($creds, is_ssl());

                if (is_wp_error($user)) {
                    $error = $user->get_error_message();
                } else {
                    // Check user roles and redirect accordingly
                    if (in_array('administrator', $user->roles, true)) {
                        wp_redirect(home_url('/admin'));
                    } elseif (in_array('parent', $user->roles, true)) {
                        wp_redirect(home_url('/parent'));
                    } else {
                        // Check if student has finished onboarding
                        $completed = get_user_meta($user->ID, 'cnm_onboarding_completed', true);
                        if (!$completed) {
                            wp_redirect(home_url('/onboarding'));
                        } else {
                            wp_redirect(home_url('/dashboard'));
                        }
                    }
                    exit;
                }
            }
        }

        echo $this->view->render('auth/login', [
            'title' => 'Student OS - Sign In',
            'error' => $error,
            'success' => $success,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET/POST /register
     */
    public function register(): void {
        $error = '';
        $success = '';
        $active_tab = 'student';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $role = isset($_POST['role']) ? sanitize_text_field($_POST['role']) : 'student';
            $active_tab = $role;

            $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
            $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
            $mobile = isset($_POST['mobile']) ? sanitize_text_field($_POST['mobile']) : '';
            $password = isset($_POST['password']) ? $_POST['password'] : '';

            if (empty($name) || empty($email) || empty($password)) {
                $error = 'Full Name, Email and Password are required fields.';
            } elseif (!is_email($email)) {
                $error = 'Please enter a valid email address.';
            } elseif (email_exists($email)) {
                $error = 'An account is already registered with this email address.';
            } else {
                // WordPress username uses the email prefix or full email if sanitized
                $username = sanitize_user(current(explode('@', $email)));
                if (username_exists($username)) {
                    $username = $username . '_' . wp_rand(10, 99);
                }

                $userId = wp_insert_user([
                    'user_login' => $username,
                    'user_email' => $email,
                    'display_name' => $name,
                    'user_pass' => $password,
                    'role' => $role
                ]);

                if (is_wp_error($userId)) {
                    $error = $userId->get_error_message();
                } else {
                    // Update role metadata
                    update_user_meta($userId, 'cnm_mobile_number', $mobile);

                    if ($role === 'student') {
                        $class = isset($_POST['class']) ? sanitize_text_field($_POST['class']) : '12';
                        $target_exam = isset($_POST['target_exam']) ? sanitize_text_field($_POST['target_exam']) : 'JEE';
                        $target_year = isset($_POST['target_year']) ? sanitize_text_field($_POST['target_year']) : date('Y');

                        update_user_meta($userId, 'cnm_class', $class);
                        update_user_meta($userId, 'cnm_target_exam', $target_exam);
                        update_user_meta($userId, 'cnm_target_year', $target_year);
                        update_user_meta($userId, 'cnm_onboarding_completed', 0); // onboarding required

                        // Log user in automatically
                        wp_set_current_user($userId);
                        wp_set_auth_cookie($userId, true);

                        wp_redirect(home_url('/onboarding'));
                        exit;
                    } elseif ($role === 'parent') {
                        // Handle student link monitoring code
                        $student_code = isset($_POST['student_code']) ? sanitize_text_field($_POST['student_code']) : '';
                        if (!empty($student_code)) {
                            $studentId = 0;
                            if (preg_match('/^CNM-(\d+)-SHARE$/', $student_code, $matches)) {
                                $studentId = (int)$matches[1];
                            } else {
                                // Try resolving new secure random code from usermeta
                                global $wpdb;
                                $studentId = (int) $wpdb->get_var($wpdb->prepare(
                                    "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_student_share_code' AND meta_value = %s LIMIT 1",
                                    $student_code
                                ));
                            }

                            if ($studentId > 0 && get_userdata($studentId)) {
                                global $wpdb;
                                $wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
                                    'parent_id'         => $userId,
                                    'student_id'        => $studentId,
                                    'relationship_type' => 'Parent',
                                    'share_token'       => bin2hex(random_bytes(24)),
                                    'created_at'        => current_time('mysql'),
                                ]);
                            }
                        }

                        // Log user in automatically
                        wp_set_current_user($userId);
                        wp_set_auth_cookie($userId, true);

                        wp_redirect(home_url('/parent'));
                        exit;
                    }
                }
            }
        }

        echo $this->view->render('auth/register', [
            'title' => 'Student OS - Join',
            'error' => $error,
            'success' => $success,
            'active_tab' => $active_tab,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET/POST /forgot-password
     */
    public function forgotPassword(): void {
        $error = '';
        $success = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $user_login = isset($_POST['user_login']) ? sanitize_text_field($_POST['user_login']) : '';
            if (empty($user_login)) {
                $error = 'Please enter your username or email address.';
            } else {
                $user = get_user_by('email', $user_login);
                if (!$user) {
                    $user = get_user_by('login', $user_login);
                }

                if (!$user) {
                    $error = 'No user account found with that email or username.';
                } else {
                    $errors = retrieve_password($user->user_login);
                    if (is_wp_error($errors)) {
                        $error = $errors->get_error_message();
                    } else {
                        $success = 'A password reset link has been dispatched to your email address.';
                    }
                }
            }
        }

        echo $this->view->render('auth/forgot-password', [
            'title' => 'Student OS - Recover Password',
            'error' => $error,
            'success' => $success,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET /logout
     */
    public function logout(): void {
        wp_logout();
        wp_redirect(home_url('/login'));
        exit;
    }
}
