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

    /**
     * Constructor.
     *
     * @param AuthenticationManager $auth
     */
    public function __construct(AuthenticationManager $auth) {
        $this->auth = $auth;
    }

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if authenticated, redirects and halts if guest.
     */
    public function handle(array $params = []): bool {
        if (!$this->auth->check()) {
            $redirectTarget = home_url($_SERVER['REQUEST_URI']);
            wp_redirect(wp_login_url($redirectTarget));
            exit;
        }
        return true;
    }
}
