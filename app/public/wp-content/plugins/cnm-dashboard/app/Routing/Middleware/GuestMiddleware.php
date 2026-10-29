<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Guest Check Middleware
 * 
 * Redirects already logged-in users to their correct workspace.
 */
class GuestMiddleware {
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
     * Constructor.
     *
     * @param AuthenticationManager $auth
     * @param AuthorizationService  $authz
     */
    public function __construct(AuthenticationManager $auth, AuthorizationService $authz) {
        $this->auth = $auth;
        $this->authz = $authz;
    }

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if guest, redirects and halts if logged-in.
     */
    public function handle(array $params = []): bool {
        if ($this->auth->check()) {
            if ($this->authz->hasRole('student')) {
                wp_redirect(home_url('/dashboard'));
            } elseif ($this->authz->hasRole('parent')) {
                wp_redirect(home_url('/parent'));
            } elseif ($this->authz->hasRole('mentor') || $this->authz->hasRole('tutor') || $this->authz->hasRole('cnm_tutor') || $this->authz->hasRole('instructor')) {
                wp_redirect(home_url('/admin/mentoring'));
            } else {
                wp_redirect(admin_url());
            }
            exit;
        }
        return true;
    }
}
