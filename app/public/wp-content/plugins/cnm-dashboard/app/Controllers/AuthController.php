<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\AuthRateLimiter;
use CNM\Dashboard\Services\Auth\GoogleOAuthService;
use CNM\Dashboard\Services\Auth\MobileOtpAuthService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller managing custom Login, Registration, Forgot Password, Reset Password,
 * Mobile OTP, Google OAuth 2.0, and Logout actions.
 */
class AuthController
{
    public const UNIFORM_LOGIN_ERROR = 'Invalid email or password. Please try again.';
    public const UNIFORM_FORGOT_PASSWORD_SUCCESS = 'If an account exists for that email, a password reset link has been sent.';

    /**
     * Common weak passwords rejected on signup and password reset.
     *
     * @var string[]
     */
    protected const WEAK_PASSWORDS = [
        'password',
        'password1',
        'password123',
        'passw0rd',
        '12345678',
        '123456789',
        '1234567890',
        '00000000',
        '11111111',
        '87654321',
        '987654321',
        'qwerty123',
        'qwertyui',
        'abc12345',
        'admin123',
        'welcome1',
        'letmein1',
        'iloveyou',
        'student123',
        'cnm12345',
    ];

    protected View $view;
    protected AssetManager $assets;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected AuthRateLimiter $rateLimiter;
    protected MobileOtpAuthService $otpService;
    protected GoogleOAuthService $googleOAuth;

    /**
     * Constructor (preserves 4-argument compatibility for existing callers and container wiring).
     */
    public function __construct(
        View $view,
        AssetManager $assets,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        ?AuthRateLimiter $rateLimiter = null,
        ?MobileOtpAuthService $otpService = null,
        ?GoogleOAuthService $googleOAuth = null
    ) {
        $this->view = $view;
        $this->assets = $assets;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->rateLimiter = $rateLimiter ?? new AuthRateLimiter();
        $this->otpService = $otpService ?? new MobileOtpAuthService($this->rateLimiter);
        $this->googleOAuth = $googleOAuth ?? new GoogleOAuthService();
    }

    /**
     * Validate password strength: reject whitespace-only, enforce 8..128 chars,
     * and reject common weak / single-character repeated passwords.
     *
     * Returns null when valid, or a student-friendly validation error string.
     */
    public static function validatePasswordStrength(string $password): ?string
    {
        if (trim($password) === '') {
            return 'Password cannot be empty or whitespace only.';
        }

        $len = strlen($password);
        if ($len < 8) {
            return 'Password must be at least 8 characters long.';
        }

        if ($len > 128) {
            return 'Password must not exceed 128 characters.';
        }

        if (preg_match('/^(.)\1+$/u', $password)) {
            return 'Please choose a stronger password that does not repeat a single character.';
        }

        $lower = strtolower(trim($password));
        if (in_array($lower, self::WEAK_PASSWORDS, true)) {
            return 'This password is too common. Please choose a stronger password.';
        }

        return null;
    }

    /**
     * Map safe OAuth / auth query error codes to friendly UI messages.
     */
    protected static function mapSafeQueryError(string $code): string
    {
        return match (strtolower(trim($code))) {
            'account_disabled'             => 'Your account has been disabled. Please contact the administrator.',
            'google_oauth_unconfigured'    => 'Google Sign-In is not configured on this environment yet. Please sign in with email or mobile OTP.',
            'google_oauth_denied'          => 'Google Sign-In was cancelled. Please try again or use email/OTP.',
            'google_oauth_invalid_state'   => 'Your Google Sign-In session expired. Please try again.',
            'google_oauth_invalid_request' => 'Incomplete Google Sign-In response. Please try again.',
            'google_token_exchange_failed',
            'google_profile_fetch_failed'  => 'Could not complete Google Sign-In right now. Please try again or use email sign-in.',
            'google_email_unverified'      => 'Your Google account must have a verified email address to sign in.',
            'google_account_not_found'     => 'No CNM account was found for that Google email. Please create an account first or sign in with your registered email.',
            'invalid_logout_nonce'         => 'Security check failed while signing out. Please try again.',
            default                        => '',
        };
    }

    /**
     * GET/POST /login
     */
    public function login(): void
    {
        $error = '';
        $success = '';
        $redirectTo = !empty($_REQUEST['redirect_to']) ? wp_validate_redirect((string) $_REQUEST['redirect_to'], '') : '';
        $resetSuccess = (isset($_GET['reset']) && $_GET['reset'] === 'success');
        if ($resetSuccess) {
            $success = 'Password updated successfully. Please sign in with your new password.';
        } elseif (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
            $success = 'You have been signed out safely.';
        }

        if (!empty($_GET['oauth_error']) && is_scalar($_GET['oauth_error'])) {
            $mapped = self::mapSafeQueryError((string) $_GET['oauth_error']);
            if ($mapped !== '') {
                $error = $mapped;
            }
        } elseif (!empty($_GET['error']) && is_scalar($_GET['error'])) {
            $mapped = self::mapSafeQueryError((string) $_GET['error']);
            if ($mapped !== '') {
                $error = $mapped;
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!isset($_POST['cnm_login_nonce']) || !wp_verify_nonce((string) $_POST['cnm_login_nonce'], 'cnm_login_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on login.');
            } else {
                $log_input = isset($_POST['log']) ? sanitize_text_field((string) $_POST['log']) : '';
                $password = isset($_POST['pwd']) ? (string) $_POST['pwd'] : '';
                $normIdentifier = strtolower(trim($log_input));

                $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_LOGIN, $normIdentifier);
                if (!$rl['allowed']) {
                    $error = sprintf(
                        'Too many sign-in attempts. Please wait %d seconds and try again.',
                        (int) $rl['retry_after']
                    );
                    if (!headers_sent()) {
                        status_header(429);
                        header('Retry-After: ' . (int) $rl['retry_after']);
                    }
                    error_log('CNM Auth - Login rate limit exceeded.');
                } elseif (empty($log_input) || empty($password)) {
                    $error = 'Email Address and Password are required fields.';
                } elseif (!is_email($log_input)) {
                    $error = 'Please enter a valid email address.';
                } else {
                    $username = $log_input;
                    $user_obj = get_user_by('email', $log_input);
                    if ($user_obj) {
                        $username = $user_obj->user_login;
                    }

                    $creds = [
                        'user_login'    => $username,
                        'user_password' => $password,
                        'rememberme'    => false,
                    ];

                    $user = wp_signon($creds, is_ssl());

                    if (is_wp_error($user)) {
                        $errCode = (string) $user->get_error_code();
                        // Preserve disabled-account message ONLY when credentials were valid and authenticate filter rejected disabled user
                        if ($errCode === 'cnm_account_disabled') {
                            $error = 'Your account has been disabled. Please contact the administrator.';
                        } else {
                            // Uniform anti-enumeration error (does not leak whether email exists)
                            $error = self::UNIFORM_LOGIN_ERROR;
                        }
                        error_log('CNM Auth - Signon failure: Code = ' . $errCode);
                    } else {
                        // Fail-closed check if account is manually disabled
                        $isDisabled = get_user_meta($user->ID, 'cnm_account_disabled', true);
                        if ($isDisabled) {
                            wp_logout();
                            $error = 'Your account has been disabled. Please contact the administrator.';
                            error_log('CNM Auth - Blocked login for disabled user ID: ' . $user->ID);
                        } else {
                            $this->rateLimiter->clear(AuthRateLimiter::ACTION_LOGIN, $normIdentifier);
                            error_log('CNM Auth - Signon success for user ID: ' . $user->ID);

                            $dest = MobileOtpAuthService::resolvePostLoginRedirect($user, $redirectTo);
                            wp_redirect($dest);
                            exit;
                        }
                    }
                }
            }
        }

        $googleStartUrl = home_url('/auth/google/start');
        if ($redirectTo !== '') {
            $googleStartUrl = add_query_arg('redirect_to', $redirectTo, $googleStartUrl);
        }

        echo $this->view->render('auth/login', [
            'title'                 => 'Sign In — CNM Student Portal',
            'error'                 => $error,
            'success'               => $success,
            'resetSuccess'          => $resetSuccess,
            'redirectTo'            => $redirectTo,
            'googleOAuthConfigured' => $this->googleOAuth->isConfigured(),
            'googleOAuthStartUrl'   => $googleStartUrl,
            'otpNonce'              => wp_create_nonce('cnm_otp_auth'),
            'otpSendUrl'            => rest_url('cnm-dashboard/v1/auth/otp/send'),
            'otpVerifyUrl'          => rest_url('cnm-dashboard/v1/auth/otp/verify'),
            'app_css_url'           => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'            => $this->assets->getScriptUrl('js/app.js'),
            'version'               => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET/POST /register & /signup
     */
    public function register(): void
    {
        $error = '';
        $success = '';
        $active_tab = 'student';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!isset($_POST['cnm_register_nonce']) || !wp_verify_nonce((string) $_POST['cnm_register_nonce'], 'cnm_register_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on register.');
            } else {
                $role = 'student';
                $active_tab = 'student';

                $name = isset($_POST['name']) ? sanitize_text_field((string) $_POST['name']) : '';
                $email = isset($_POST['email']) ? sanitize_email((string) $_POST['email']) : '';
                $mobile = isset($_POST['mobile']) ? sanitize_text_field((string) $_POST['mobile']) : '';
                $mobile = preg_replace('/\s+/', '', $mobile);
                $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
                $dobRaw = isset($_POST['dob']) ? sanitize_text_field((string) $_POST['dob']) : '';
                $dobNormalized = $dobRaw !== '' ? \CNM\Dashboard\Services\Privacy\DpdpComplianceService::normalizeDob($dobRaw) : null;
                $isMinorApplicant = $dobNormalized !== null && \CNM\Dashboard\Services\Privacy\DpdpComplianceService::isMinor($dobNormalized);
                $guardianName = isset($_POST['guardian_name']) ? sanitize_text_field((string) $_POST['guardian_name']) : '';
                $guardianEmail = isset($_POST['guardian_email']) ? sanitize_email((string) $_POST['guardian_email']) : '';
                $isLegalForm = !empty($_POST['_cnm_legal_form_present']);
                $acceptedLegal = !empty($_POST['accept_legal']) && (string) $_POST['accept_legal'] === '1';

                $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_SIGNUP, strtolower(trim($email)));
                if (!$rl['allowed']) {
                    $error = sprintf(
                        'Too many registration attempts. Please wait %d seconds and try again.',
                        (int) $rl['retry_after']
                    );
                    if (!headers_sent()) {
                        status_header(429);
                        header('Retry-After: ' . (int) $rl['retry_after']);
                    }
                } elseif (empty($name) || empty($email) || empty($mobile) || empty($password)) {
                    $error = 'Full Name, Email, Mobile Number and Password are required fields.';
                } elseif (strlen($name) < 2 || strlen($name) > 100) {
                    $error = 'Full Name must be between 2 and 100 characters.';
                } elseif (!preg_match('/^[\p{L}\s\-\'\.]+$/u', $name)) {
                    $error = 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.';
                } elseif (!is_email($email)) {
                    $error = 'Please enter a valid email address.';
                } elseif (email_exists($email)) {
                    $error = 'An account is already registered with this email address.';
                } elseif (!cnm_is_valid_indian_mobile((string) $mobile)) {
                    $error = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9, and cannot be a test/placeholder number).';
                } elseif (($pwdErr = self::validatePasswordStrength($password)) !== null) {
                    $error = $pwdErr;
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
                        'meta_key'   => 'cnm_mobile_number',
                        'meta_value' => $mobile,
                        'number'     => 1,
                        'fields'     => 'ID',
                    ]);
                    if (!empty($existing_mobile)) {
                        $error = 'A user is already registered with this mobile number.';
                    } else {
                        $username = sanitize_user(current(explode('@', $email)));
                        if (username_exists($username)) {
                            $username = $username . '_' . wp_rand(10, 99);
                        }

                        $userId = wp_insert_user([
                            'user_login'   => $username,
                            'user_email'   => $email,
                            'display_name' => $name,
                            'user_pass'    => $password,
                            'role'         => $role,
                        ]);

                        if (is_wp_error($userId)) {
                            $error = $userId->get_error_message();
                        } else {
                            update_user_meta($userId, 'cnm_mobile_number', $mobile);

                            if ($role === 'student') {
                                $class = isset($_POST['class']) ? sanitize_text_field((string) $_POST['class']) : '12';
                                $target_exam = isset($_POST['target_exam']) ? sanitize_text_field((string) $_POST['target_exam']) : 'JEE';
                                $target_year = isset($_POST['target_year']) && !empty($_POST['target_year']) ? sanitize_text_field((string) $_POST['target_year']) : (string) ((int) date('Y') + 1);

                                update_user_meta($userId, 'cnm_class', $class);
                                update_user_meta($userId, 'cnm_academic_class', $class);
                                update_user_meta($userId, 'cnm_target_exam', $target_exam);
                                update_user_meta($userId, 'cnm_target_year', $target_year);
                                update_user_meta($userId, 'cnm_onboarding_completed', 0);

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
                                        'CNM EMAIL SUCCESS - Recipient: %s | Subject: %s | SMTP Host: %s | SMTP Port: %s | Status: Success | Message: Welcome Email Delivered',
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
            'title'       => 'Student OS - Join',
            'error'       => $error,
            'success'     => $success,
            'active_tab'  => $active_tab,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $this->assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET/POST /forgot-password
     */
    public function forgotPassword(): void
    {
        $error = '';
        $success = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!isset($_POST['cnm_forgot_password_nonce']) || !wp_verify_nonce((string) $_POST['cnm_forgot_password_nonce'], 'cnm_forgot_password_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
                error_log('CNM Auth - Nonce verification failed on forgot password.');
            } else {
                $user_login = isset($_POST['user_login']) ? sanitize_email((string) $_POST['user_login']) : '';
                $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_FORGOT_PASSWORD, strtolower(trim($user_login)));

                if (!$rl['allowed']) {
                    $error = sprintf(
                        'Too many password reset requests. Please wait %d seconds and try again.',
                        (int) $rl['retry_after']
                    );
                    if (!headers_sent()) {
                        status_header(429);
                        header('Retry-After: ' . (int) $rl['retry_after']);
                    }
                } elseif (empty($user_login)) {
                    $error = 'Please enter your email address.';
                } elseif (!is_email($user_login)) {
                    $error = 'Please enter a valid email address.';
                } else {
                    $user = get_user_by('email', $user_login);

                    if ($user) {
                        $errors = retrieve_password($user->user_login);
                        if (is_wp_error($errors)) {
                            error_log('CNM Auth - retrieve_password error for user ID ' . $user->ID . ': ' . $errors->get_error_code());
                        } else {
                            global $cnm_last_smtp_host, $cnm_last_smtp_port;
                            error_log(sprintf(
                                'CNM EMAIL SUCCESS - Recipient: %s | Subject: [CNM Student Dashboard] Password Reset | SMTP Host: %s | SMTP Port: %s | Status: Success | Message: Password Reset Email Delivered',
                                $user->user_email,
                                $cnm_last_smtp_host ?: 'Default/OS',
                                $cnm_last_smtp_port ?: 'Default/OS'
                            ));
                        }
                    }

                    // Uniform anti-enumeration success message regardless of whether account exists
                    $success = self::UNIFORM_FORGOT_PASSWORD_SUCCESS;
                }
            }
        }

        echo $this->view->render('auth/forgot-password', [
            'title'       => 'Student OS - Recover Password',
            'error'       => $error,
            'success'     => $success,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $this->assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET/POST /reset-password
     */
    public function resetPassword(): void
    {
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

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $keyValid && $user) {
            if (!isset($_POST['cnm_reset_password_nonce']) || !wp_verify_nonce((string) $_POST['cnm_reset_password_nonce'], 'cnm_reset_password_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $passwordConfirm = (string) ($_POST['password_confirm'] ?? ($_POST['password_confirmation'] ?? ''));

                $pwdError = self::validatePasswordStrength($password);
                if ($pwdError !== null) {
                    $error = $pwdError;
                } elseif ($password !== $passwordConfirm) {
                    $error = 'Passwords do not match. Please re-enter.';
                } else {
                    reset_password($user, $password);

                    // Revoke other active sessions upon password reset
                    if (class_exists('\WP_Session_Tokens')) {
                        $sessions = \WP_Session_Tokens::get_instance((int) $user->ID);
                        $currentToken = function_exists('wp_get_session_token') ? (string) wp_get_session_token() : '';
                        $sessions->destroy_others($currentToken);
                    }

                    wp_safe_redirect(home_url('/login?reset=success'));
                    exit;
                }
            }
        }

        echo $this->view->render('auth/reset-password', [
            'title'       => 'Reset Your Password — CNM',
            'error'       => $error,
            'success'     => $success,
            'keyValid'    => $keyValid,
            'key'         => $key,
            'login'       => $login,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $this->assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * GET /auth/google/start
     */
    public function startGoogleOAuth(): void
    {
        $redirectTo = !empty($_GET['redirect_to']) ? wp_validate_redirect((string) $_GET['redirect_to'], '') : '';
        $result = $this->googleOAuth->buildAuthorizationUrl($redirectTo);

        if (empty($result['ok']) || empty($result['url'])) {
            $errCode = (string) ($result['code'] ?? 'google_oauth_unconfigured');
            wp_safe_redirect(add_query_arg('oauth_error', $errCode, home_url('/login')));
            exit;
        }

        wp_redirect((string) $result['url']);
        exit;
    }

    /**
     * GET /auth/google/callback
     */
    public function handleGoogleOAuthCallback(): void
    {
        $code = isset($_GET['code']) && is_scalar($_GET['code']) ? (string) $_GET['code'] : '';
        $state = isset($_GET['state']) && is_scalar($_GET['state']) ? (string) $_GET['state'] : '';
        $errorParam = isset($_GET['error']) && is_scalar($_GET['error']) ? (string) $_GET['error'] : '';

        $result = $this->googleOAuth->handleCallback($code, $state, $errorParam);

        if (!empty($result['ok']) && !empty($result['redirect_url'])) {
            wp_safe_redirect((string) $result['redirect_url']);
            exit;
        }

        $errCode = (string) ($result['code'] ?? 'google_oauth_invalid_request');
        wp_safe_redirect(add_query_arg('oauth_error', $errCode, home_url('/login')));
        exit;
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/auth/otp/send
     */
    public function sendOtpRest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $csrfCheck = $this->verifyOtpRestCsrf($request);
        if (is_wp_error($csrfCheck)) {
            return $csrfCheck;
        }

        $mobile = (string) ($request->get_param('mobile') ?? '');
        $result = $this->otpService->sendOtp($mobile);

        return $this->buildOtpRestResponse($result);
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/auth/otp/verify
     */
    public function verifyOtpRest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $csrfCheck = $this->verifyOtpRestCsrf($request);
        if (is_wp_error($csrfCheck)) {
            return $csrfCheck;
        }

        $mobile = (string) ($request->get_param('mobile') ?? '');
        $otp = (string) ($request->get_param('otp') ?? '');
        $redirectTo = (string) ($request->get_param('redirect_to') ?? '');

        $result = $this->otpService->verifyOtp($mobile, $otp, $redirectTo);

        return $this->buildOtpRestResponse($result);
    }

    /**
     * POST /logout (nonce-verified) & signed GET /logout?_wpnonce=...
     *
     * Prevents cross-site logout CSRF while preserving compatibility with signed header links.
     */
    public function logout(): void
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($method === 'POST') {
            $nonce = (string) ($_POST['cnm_logout_nonce'] ?? $_POST['_wpnonce'] ?? '');
            if ($this->isValidLogoutNonce($nonce)) {
                wp_logout();
                wp_safe_redirect(home_url('/login?logged_out=1'));
                exit;
            }

            if (!headers_sent()) {
                status_header(403);
            }
            wp_die(
                esc_html__('Security check failed. Please go back, refresh the page, and try signing out again.', 'cnm-dashboard'),
                esc_html__('Sign Out Verification Failed', 'cnm-dashboard'),
                ['response' => 403]
            );
            return;
        }

        // GET /logout: allow signed links with valid _wpnonce immediately
        $getNonce = (string) ($_GET['_wpnonce'] ?? $_GET['cnm_logout_nonce'] ?? '');
        if ($getNonce !== '' && $this->isValidLogoutNonce($getNonce)) {
            wp_logout();
            wp_safe_redirect(home_url('/login?logged_out=1'));
            exit;
        }

        // Unsigned GET /logout: render accessible 1-click CSRF-protected POST confirmation page
        $confirmNonce = wp_create_nonce('cnm_logout_action');
        $actionUrl = esc_url(home_url('/logout'));
        $cancelUrl = esc_url(home_url('/dashboard'));

        $confirmHtml = '<main id="main-content" class="cnm-auth-stage" tabindex="-1" style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;">'
            . '<div class="cnm-card cnm-glass-card cnm-auth-card" style="max-width:440px;width:100%;padding:36px;border-radius:16px;text-align:center;">'
            . '<h1 class="cnm-title-page" style="font-size:24px;margin:0 0 12px;">Confirm Sign Out</h1>'
            . '<p class="cnm-text-body" style="margin:0 0 24px;color:var(--cnm-ink-secondary, #CBD5E1);">Are you sure you want to sign out of your CNM workspace?</p>'
            . '<form method="POST" action="' . $actionUrl . '" style="display:flex;flex-direction:column;gap:12px;">'
            . '<input type="hidden" name="cnm_logout_nonce" value="' . esc_attr($confirmNonce) . '">'
            . '<button type="submit" class="cnm-btn cnm-btn-primary" style="width:100%;min-height:46px;font-size:15px;">Sign Out</button>'
            . '<a href="' . $cancelUrl . '" class="cnm-btn" style="display:inline-flex;align-items:center;justify-content:center;width:100%;min-height:44px;text-decoration:none;">Cancel and Return</a>'
            . '</form>'
            . '</div>'
            . '</main>';

        echo $this->view->render('layouts/dashboard', [
            'title'       => 'Sign Out — CNM Student Portal',
            'content'     => $confirmHtml,
            'isAuthPage'  => true,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $this->assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ]);
    }

    /**
     * Validate a logout nonce against either CNM custom logout action or WP core log-out action.
     */
    protected function isValidLogoutNonce(string $nonce): bool
    {
        if ($nonce === '') {
            return false;
        }
        return (bool) wp_verify_nonce($nonce, 'cnm_logout_action')
            || (bool) wp_verify_nonce($nonce, 'log-out');
    }

    /**
     * Validate CSRF nonce & same-origin headers for public OTP REST endpoints.
     *
     * @return true|WP_Error
     */
    protected function verifyOtpRestCsrf(WP_REST_Request $request)
    {
        $secFetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($secFetchSite === 'cross-site') {
            return new WP_Error(
                'cnm_otp_cross_site',
                'Cross-site OTP requests are not allowed.',
                ['status' => 403]
            );
        }

        $nonce = (string) ($request->get_param('nonce')
            ?: $request->get_param('cnm_otp_nonce')
            ?: $request->get_header('X-CNM-OTP-Nonce')
            ?: $request->get_header('X-WP-Nonce')
            ?: '');

        $valid = ($nonce !== '') && (
            (bool) wp_verify_nonce($nonce, 'cnm_otp_auth')
            || (bool) wp_verify_nonce($nonce, 'wp_rest')
        );

        if (!$valid) {
            return new WP_Error(
                'cnm_otp_invalid_nonce',
                'Security check failed. Please refresh the sign-in page and try again.',
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Convert MobileOtpAuthService result array into a WP_REST_Response with proper headers.
     *
     * @param array<string, mixed> $result
     */
    protected function buildOtpRestResponse(array $result): WP_REST_Response
    {
        $status = (int) ($result['status'] ?? (!empty($result['ok']) ? 200 : 400));
        $payload = $result;
        unset($payload['status']);

        $response = new WP_REST_Response($payload, $status);
        if (!empty($result['retry_after'])) {
            $response->header('Retry-After', (string) (int) $result['retry_after']);
        }
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate');

        return $response;
    }
}
