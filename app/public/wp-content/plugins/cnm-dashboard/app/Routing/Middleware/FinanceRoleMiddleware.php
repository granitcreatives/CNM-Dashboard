<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Finance Authorization Middleware (`cnm_finance` / `manage_cnm_commerce`).
 */
class FinanceRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageCommerce($user),
            'Access Denied. You do not have the required permissions (manage_cnm_commerce) to view the Finance & Orders console.'
        );
    }
}
