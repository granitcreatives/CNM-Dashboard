<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Admin Authorization Middleware
 * 
 * Verifies that the user has Administrator or authorized Staff access permissions.
 * Destination-specific granular capabilities (e.g. manage_options, manage_cnm_crm, manage_cnm_doubts)
 * are enforced by the destination controllers.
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
     * @return bool Returns true if administrator or authorized staff, blocks request with 403 otherwise.
     */
    public function handle(array $params = []): bool {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $userId = get_current_user_id();
        $user = wp_get_current_user();
        $roles = (array) ($user ? $user->roles : []);

        // Allow administrators or authorized staff roles / management capabilities
        $isAuthorizedStaff = current_user_can('manage_options')
            || user_can($userId, 'manage_cnm_crm')
            || user_can($userId, 'manage_cnm_doubts')
            || in_array('administrator', $roles, true)
            || in_array('tutor', $roles, true)
            || in_array('cnm_tutor', $roles, true);

        if (!$isAuthorizedStaff) {
            wp_die(
                'Access Denied. You do not have the required permissions to view this Administration page.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }
        return true;
    }
}
