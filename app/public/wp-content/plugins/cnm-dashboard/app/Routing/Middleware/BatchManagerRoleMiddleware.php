<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Batch Manager Authorization Middleware (`cnm_batch_manager` / `manage_cnm_batches`).
 */
class BatchManagerRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageBatches($user),
            'Access Denied. You do not have the required permissions (manage_cnm_batches) to view the Batches & Live Sessions console.'
        );
    }
}
