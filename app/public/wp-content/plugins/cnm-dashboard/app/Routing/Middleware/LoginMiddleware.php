<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthenticationManager;

/**
 * Login Authentication Middleware
 * 
 * Halts requests and redirects guests to the WordPress login panel.
 */
class LoginMiddleware {
    /**
     * The Authentication Manager.
     *
     * @var AuthenticationManager
     */
    protected AuthenticationManager $auth;

    protected \CNM\Dashboard\Services\Auth\AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param AuthenticationManager $auth
     * @param \CNM\Dashboard\Services\Auth\AuthorizationService $authz
     */
    public function __construct(AuthenticationManager $auth, \CNM\Dashboard\Services\Auth\AuthorizationService $authz) {
        $this->auth = $auth;
        $this->authz = $authz;
    }

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if authenticated, redirects and halts if guest.
     */
    public function handle(array $params = []): bool {
        if (!$this->auth->check()) {
            wp_redirect(home_url('/login'));
            exit;
        }

        $userId = $this->auth->id();
        if (!$this->auth->validateSession() || ($userId > 0 && get_user_meta($userId, 'cnm_account_disabled', true))) {
            if ($userId > 0 && class_exists('\WP_Session_Tokens')) {
                \WP_Session_Tokens::get_instance($userId)->destroy_all();
            }
            wp_logout();
            wp_redirect(home_url('/login?error=account_disabled'));
            exit;
        }

        // If logged-in student has not completed onboarding, force redirection to onboarding wizard
        // Administrators are excluded to allow dashboard debugging/switching
        if ($this->authz->hasRole('student') && !current_user_can('manage_options')) {
            $completed = get_user_meta($this->auth->id(), 'cnm_onboarding_completed', true);
            if (!$completed) {
                $current_path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
                $homeUrlPath = parse_url(home_url(), PHP_URL_PATH) ?: '';
                $relativeSubpath = '/' . ltrim(substr($current_path, strlen($homeUrlPath)), '/');

                if (rtrim($relativeSubpath, '/') !== '/onboarding') {
                    wp_redirect(home_url('/onboarding'));
                    exit;
                }
            }
        }

        return true;
    }
}
