<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Counsellor Authorization Middleware (`cnm_counsellor` / `manage_cnm_counselling`).
 */
class CounsellorRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageCounselling($user),
            'Access Denied. You do not have the required permissions (manage_cnm_counselling) to view this Counselling console.'
        );
    }
}
