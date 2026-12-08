<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Ops & Queue Health Authorization Middleware (`manage_options` / `manage_cnm_ops`).
 */
class OpsAdminRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageQueues($user),
            'Access Denied. You do not have the required permissions to view the Ops & Queue Monitor.'
        );
    }
}
