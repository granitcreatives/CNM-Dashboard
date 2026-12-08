<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Doubt Staff Authorization Middleware
 * 
 * Verifies that the user has Tutor or Doubt Desk management permissions.
 */
class DoubtStaffRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if authorized tutor/doubt staff, blocks request with 403 otherwise.
     */
    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageDoubts($user),
            'Access Denied. You do not have the required permissions to view the Doubt Desk.'
        );
    }
}
