<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Content Editor Authorization Middleware (`cnm_content_editor` / `manage_cnm_curriculum`).
 */
class ContentEditorRoleMiddleware {
    use StaffRoleMiddlewareTrait;

    public function handle(array $params = []): bool {
        return $this->enforceStaffAuthorization(
            static fn(\WP_User $user): bool => AuthorizationService::canManageCurriculum($user),
            'Access Denied. You do not have the required permissions (manage_cnm_curriculum) to view this Curriculum console.'
        );
    }
}
