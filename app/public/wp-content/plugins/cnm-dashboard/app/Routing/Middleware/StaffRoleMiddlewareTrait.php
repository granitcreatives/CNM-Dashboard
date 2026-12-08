<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Shared authentication and authorization enforcement helper for staff role middlewares.
 */
trait StaffRoleMiddlewareTrait {
    protected AuthorizationService $authz;

    public function __construct(?AuthorizationService $authz = null) {
        $this->authz = $authz ?? cnm_app(AuthorizationService::class);
    }

    /**
     * Enforce login redirect and 403 authorization gate uniformly across staff consoles.
     */
    protected function enforceStaffAuthorization(callable $check, string $deniedMessage): bool {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $user = wp_get_current_user();
        if (!$user || !$user->exists() || !$check($user)) {
            wp_die(
                $deniedMessage,
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        return true;
    }
}
