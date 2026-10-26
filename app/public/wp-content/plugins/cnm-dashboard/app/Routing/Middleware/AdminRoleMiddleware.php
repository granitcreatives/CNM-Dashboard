<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Admin Authorization Middleware
 * 
 * Strictly verifies that the user has Administrator access permissions (manage_options).
 * Narrowly scoped staff consoles (e.g. Doubt Desk, CRM Identities) use dedicated
 * role middlewares (DoubtStaffRoleMiddleware, CrmStaffRoleMiddleware).
 */
class AdminRoleMiddleware {
    /**
     * The Authorization Service.
     *
     * @var AuthorizationService
     */
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param AuthorizationService $authz
     */
    public function __construct(AuthorizationService $authz) {
        $this->authz = $authz;
    }

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if administrator, blocks request with 403 otherwise.
     */
    public function handle(array $params = []): bool {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        // Strictly enforce administrator check directly using WP cap to prevent bypasses
        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. You do not have the required permissions to view this Administration page.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        return true;
    }
}
