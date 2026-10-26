<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Doubt Staff Authorization Middleware
 * 
 * Verifies that the user has Tutor or Doubt Desk management permissions.
 */
class DoubtStaffRoleMiddleware {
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
     * @return bool Returns true if authorized tutor/doubt staff, blocks request with 403 otherwise.
     */
    public function handle(array $params = []): bool {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $userId = get_current_user_id();
        $user = wp_get_current_user();
        $roles = (array) ($user ? $user->roles : []);

        $isAuthorized = current_user_can('manage_options')
            || user_can($userId, 'manage_cnm_doubts')
            || in_array('administrator', $roles, true)
            || in_array('tutor', $roles, true)
            || in_array('cnm_tutor', $roles, true);

        if (!$isAuthorized) {
            wp_die(
                'Access Denied. You do not have the required permissions to view the Doubt Desk.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        return true;
    }
}
