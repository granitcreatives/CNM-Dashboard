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
        $redirectTo = !empty($_REQUEST['redirect_to']) ? wp_validate_redirect($_REQUEST['redirect_to'], '') : '';
        $resetSuccess = (isset($_GET['reset']) && $_GET['reset'] === 'success');
        if ($resetSuccess && empty($success)) {
            $success = 'Password updated successfully. Please sign in with your new password.';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_POST['cnm_login_nonce']) || !wp_verify_nonce($_POST['cnm_login_nonce'], 'cnm_login_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on login.');
            } else {
                $log_input = isset($_POST['log']) ? sanitize_text_field($_POST['log']) : '';
            $password = isset($_POST['pwd']) ? $_POST['pwd'] : '';

            error_log("CNM Auth - Login attempt initiated for input: '{$log_input}'");

            if (empty($log_input) || empty($password)) {
                $error = 'Email Address and Password are required fields.';
                error_log("CNM Auth - Empty credentials provided.");
            } elseif (!is_email($log_input)) {
                $error = 'Please enter a valid email address.';
                error_log("CNM Auth - Invalid email format provided: '{$log_input}'");
            } else {
                $username = $log_input;
                
                // Swap email for exact matching user_login prior to calling wp_signon
                $user_obj = get_user_by('email', $log_input);
                if ($user_obj) {
                    $username = $user_obj->user_login;
                    error_log("CNM Auth - Email '{$log_input}' resolved to username '{$username}'");
                } else {
                    error_log("CNM Auth - Email '{$log_input}' not found in database.");
                }

                $creds = [
                    'user_login'    => $username,
                    'user_password' => $password,
                    'rememberme'    => false
                ];

                $user = wp_signon($creds, is_ssl());

                if (is_wp_error($user)) {
                    $error = strip_tags($user->get_error_message());
                    error_log("CNM Auth - Signon failure: Code = " . $user->get_error_code() . " | Message = " . $error);
                } else {
                    // Check if student account is manually disabled
                    $isDisabled = get_user_meta($user->ID, 'cnm_account_disabled', true);
                    if ($isDisabled) {
                         wp_logout();
                         $error = 'Your account has been disabled. Please contact the administrator.';
                         error_log("CNM Auth - Blocked login for disabled student ID: " . $user->ID);
                    } else {
                        error_log("CNM Auth - Signon success for user ID: " . $user->ID);

                        // Check user roles and redirect accordingly
                        if (in_array('administrator', $user->roles, true)) {
                            wp_redirect(home_url('/admin'));
                        } elseif (in_array('parent', $user->roles, true)) {
                            wp_redirect(home_url('/parent'));
                        } elseif (!empty(array_intersect((array) $user->roles, ['mentor', 'tutor', 'cnm_tutor', 'instructor']))) {
                            wp_redirect(home_url('/admin/mentoring'));
                        } else {
                            // Check if student has finished onboarding
                            $completed = get_user_meta($user->ID, 'cnm_onboarding_completed', true);
                            if (!$completed) {
                                if (!empty($redirectTo)) {
                                    update_user_meta($user->ID, 'cnm_post_onboarding_redirect', $redirectTo);
                                }
                                wp_redirect(home_url('/onboarding'));
                            } else {
                                $dest = !empty($redirectTo) ? $redirectTo : home_url('/dashboard');
                                wp_redirect($dest);
                            }
                        }
                        exit;
                    }
                }
            }
        }
        }

        echo $this->view->render('auth/login', [
            'title'        => 'Sign In — CNM Student Portal',
            'error'        => $error,
            'success'      => $success,
            'resetSuccess' => $resetSuccess,
            'redirectTo'   => $redirectTo,
            'app_css_url'  => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'   => $this->assets->getScriptUrl('js/app.js'),
            'version'      => cnm_config('app.version', '1.0.0'),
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
            if (!isset($_POST['cnm_register_nonce']) || !wp_verify_nonce($_POST['cnm_register_nonce'], 'cnm_register_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on register.');
            } else {
                $role = 'student';
                $active_tab = 'student';

            $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
            $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
            $mobile = isset($_POST['mobile']) ? sanitize_text_field($_POST['mobile']) : '';
            $mobile = preg_replace('/\s+/', '', $mobile); // Strip spaces
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $dobRaw = isset($_POST['dob']) ? sanitize_text_field((string) $_POST['dob']) : '';
            $dobNormalized = $dobRaw !== '' ? \CNM\Dashboard\Services\Privacy\DpdpComplianceService::normalizeDob($dobRaw) : null;
            $isMinorApplicant = $dobNormalized !== null && \CNM\Dashboard\Services\Privacy\DpdpComplianceService::isMinor($dobNormalized);
            $guardianName = isset($_POST['guardian_name']) ? sanitize_text_field((string) $_POST['guardian_name']) : '';
            $guardianEmail = isset($_POST['guardian_email']) ? sanitize_email((string) $_POST['guardian_email']) : '';
            $isLegalForm = !empty($_POST['_cnm_legal_form_present']);
            $acceptedLegal = !empty($_POST['accept_legal']) && (string) $_POST['accept_legal'] === '1';

            if (empty($name) || empty($email) || empty($mobile) || empty($password)) {
                $error = 'Full Name, Email, Mobile Number and Password are required fields.';
            } elseif (strlen($name) < 2 || strlen($name) > 100) {
                $error = 'Full Name must be between 2 and 100 characters.';
            } elseif (!preg_match('/^[\p{L}\s\-\'\.]+$/u', $name)) {
                $error = 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.';
            } elseif (!is_email($email)) {
                $error = 'Please enter a valid email address.';
            } elseif (email_exists($email)) {
                $error = 'An account is already registered with this email address.';
            } elseif (!cnm_is_valid_indian_mobile($mobile)) {
                $error = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9, and cannot be a test/placeholder number).';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters long.';
            } elseif ($dobRaw !== '' && $dobNormalized === null) {
                $error = 'Please enter a valid Date of Birth.';
            } elseif ($isMinorApplicant && $isLegalForm && (mb_strlen($guardianName) < 2 || !is_email($guardianEmail))) {
                $error = 'For learners under 18 (India DPDP Act 2023), a Parent or Guardian Name and valid Email Address are required for verifiable parental consent.';
            } elseif ($isMinorApplicant && $guardianEmail !== '' && !is_email($guardianEmail)) {
                $error = 'Please enter a valid Parent or Guardian email address.';
            } elseif ($isLegalForm && !$acceptedLegal) {
                $error = 'Please accept the Terms of Service and Privacy Policy to create your account.';
            } else {
                // Check duplicate mobile number
                $existing_mobile = get_users([
                    'meta_key' => 'cnm_mobile_number',
                    'meta_value' => $mobile,
                    'number' => 1,
                    'fields' => 'ID'
                ]);
                if (!empty($existing_mobile)) {
                    $error = 'A user is already registered with this mobile number.';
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
                            $target_year = isset($_POST['target_year']) && !empty($_POST['target_year']) ? sanitize_text_field($_POST['target_year']) : (string) ((int) date('Y') + 1);

                            update_user_meta($userId, 'cnm_class', $class);
                            update_user_meta($userId, 'cnm_academic_class', $class);
                            update_user_meta($userId, 'cnm_target_exam', $target_exam);
                            update_user_meta($userId, 'cnm_target_year', $target_year);
                            update_user_meta($userId, 'cnm_onboarding_completed', 0); // onboarding required

                            // DPDP Act 2023 DOB, Consent Ledger & Verifiable Parental Consent
                            try {
                                $dpdp = new \CNM\Dashboard\Services\Privacy\DpdpComplianceService();
                                if ($dobNormalized !== null) {
                                    update_user_meta($userId, 'cnm_student_dob', $dobNormalized);
                                    update_user_meta($userId, 'cnm_is_minor', $isMinorApplicant ? 1 : 0);
                                }
                                $dpdp->recordConsent(
                                    (int) $userId,
                                    'terms_and_privacy',
                                    \CNM\Dashboard\Services\Privacy\DpdpComplianceService::POLICY_VERSION_PRIVACY,
                                    $isLegalForm ? $acceptedLegal : true,
                                    [
                                        'source'   => $isLegalForm ? 'web_register_form' : 'programmatic_register',
                                        'is_minor' => $isMinorApplicant,
                                    ]
                                );
                                if ($isMinorApplicant && mb_strlen($guardianName) >= 2 && is_email($guardianEmail)) {
                                    $dpdp->createParentalConsentRequest(
                                        (int) $userId,
                                        $dobNormalized,
                                        $guardianName,
                                        $guardianEmail,
                                        null,
                                        true
                                    );
                                }
                            } catch (\Throwable $dpdpErr) {
                                error_log('CNM Auth - DPDP consent recording notice: ' . $dpdpErr->getMessage());
                            }

                            // Safely link/create wp_cnm_identities
                            if (class_exists('\\CNM\\Dashboard\\Database\\IdentityRepository')) {
                                try {
                                    $identRepo = new \CNM\Dashboard\Database\IdentityRepository();
                                    $identRepo->ensureIdentityForWpUser($userId);
                                } catch (\Throwable $e) {
                                    error_log('CNM Auth - Failed to ensure identity on register: ' . $e->getMessage());
                                }
                            }

                            // Trigger Welcome Email
                            $subject = 'Welcome to CNM Student Dashboard';
                            $login_url = home_url('/login');
                            $email_body = "Hello {$name},\n\n"
                                        . "Welcome to the CNM Student Dashboard!\n\n"
                                        . "Your account has been successfully created. Here are your login details:\n"
                                        . "- Email Address: {$email}\n"
                                        . "- Login URL: {$login_url}\n\n"
                                        . "Instructions:\n"
                                        . "1. Visit the login URL above.\n"
                                        . "2. Log in using your email address and the password you selected during registration.\n"
                                        . "3. Complete your onboarding to configure your study tools.\n\n"
                                        . "Best regards,\n"
                                        . "CNM Student Dashboard Team";

                            $sent = wp_mail($email, $subject, $email_body);
                            if ($sent) {
                                global $cnm_last_smtp_host, $cnm_last_smtp_port;
                                error_log(sprintf(
                                    "CNM EMAIL SUCCESS - Recipient: %s | Subject: %s | SMTP Host: %s | SMTP Port: %s | Status: Success | Message: Welcome Email Delivered",
                                    $email,
                                    $subject,
                                    $cnm_last_smtp_host ?: 'Default/OS',
                                    $cnm_last_smtp_port ?: 'Default/OS'
                                ));
                            }

                            // Log user in automatically
                            wp_set_current_user($userId);
                            wp_set_auth_cookie($userId, true);

                            wp_redirect(home_url('/onboarding'));
                            exit;
                        }
                        }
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
            if (!isset($_POST['cnm_forgot_password_nonce']) || !wp_verify_nonce($_POST['cnm_forgot_password_nonce'], 'cnm_forgot_password_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on forgot password.');
            } else {
                $user_login = isset($_POST['user_login']) ? sanitize_email($_POST['user_login']) : '';
            if (empty($user_login)) {
                $error = 'Please enter your email address.';
            } elseif (!is_email($user_login)) {
                $error = 'Please enter a valid email address.';
            } else {
                $user = get_user_by('email', $user_login);

                if (!$user) {
                    $error = 'No user account found with that email address.';
                } else {
                    $errors = retrieve_password($user->user_login);
                    if (is_wp_error($errors)) {
                        $error = $errors->get_error_message();
                    } else {
                        $success = 'A password reset link has been dispatched to your email address.';
                        
                        // Log success if no mail failure was triggered
                        global $cnm_last_smtp_host, $cnm_last_smtp_port;
                        error_log(sprintf(
                            "CNM EMAIL SUCCESS - Recipient: %s | Subject: [CNM Student Dashboard] Password Reset | SMTP Host: %s | SMTP Port: %s | Status: Success | Message: Password Reset Email Delivered",
                            $user->user_email,
                            $cnm_last_smtp_host ?: 'Default/OS',
                            $cnm_last_smtp_port ?: 'Default/OS'
                        ));
                    }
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
     * GET/POST /reset-password
     */
    public function resetPassword(): void {
        $error = '';
        $success = '';
        $keyValid = false;

        $key = sanitize_text_field((string) ($_REQUEST['key'] ?? ''));
        $login = sanitize_text_field((string) ($_REQUEST['login'] ?? ''));

        $user = null;
        if (!empty($key) && !empty($login)) {
            $checkUser = check_password_reset_key($key, $login);
            if (!is_wp_error($checkUser) && $checkUser instanceof \WP_User) {
                $user = $checkUser;
                $keyValid = true;
            } else {
                $error = 'This password reset link is invalid or has expired. Please request a new link.';
            }
        } else {
            $error = 'Missing reset credentials. Please request a new password reset link.';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $keyValid && $user) {
            if (!isset($_POST['cnm_reset_password_nonce']) || !wp_verify_nonce((string) $_POST['cnm_reset_password_nonce'], 'cnm_reset_password_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $passwordConfirm = (string) ($_POST['password_confirm'] ?? ($_POST['password_confirmation'] ?? ''));

                if (strlen($password) < 8) {
                    $error = 'New password must be at least 8 characters long.';
                } elseif ($password !== $passwordConfirm) {
                    $error = 'Passwords do not match. Please re-enter.';
                } else {
                    reset_password($user, $password);
                    wp_safe_redirect(home_url('/login?reset=success'));
                    exit;
                }
            }
        }

        echo $this->view->render('auth/reset-password', [
            'title'        => 'Reset Your Password — CNM',
            'error'        => $error,
            'success'      => $success,
            'keyValid'     => $keyValid,
            'key'          => $key,
            'login'        => $login,
            'app_css_url'  => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'   => $this->assets->getScriptUrl('js/app.js'),
            'version'      => cnm_config('app.version', '1.0.0'),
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
