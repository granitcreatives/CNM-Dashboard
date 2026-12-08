<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Audit Log Authorization Middleware (`manage_options` / `manage_cnm_audit`).
 */
class AuditRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canViewAuditLog($user),
            'Access Denied. You do not have the required permissions to view the Admin Audit Trail.'
        );
    }
}
