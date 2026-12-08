<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * CRM Staff Authorization Middleware
 * 
 * Verifies that the user has CRM management permissions.
 */
class CrmStaffRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool Returns true if authorized CRM staff, blocks request with 403 otherwise.
     */
    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageCrm($user),
            'Access Denied. You do not have the required permissions to view the CRM Identities & Import console.'
        );
    }
}
