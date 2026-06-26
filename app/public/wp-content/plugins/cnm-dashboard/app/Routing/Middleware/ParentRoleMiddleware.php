<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Parent Authorization Middleware
 * 
 * Verifies that the user has Parent access permissions.
 */
class ParentRoleMiddleware {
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
     * @return bool Returns true if authorized parent, blocks request otherwise.
     */
    public function handle(array $params = []): bool {
        if (!$this->authz->hasRole('parent')) {
            wp_die(
                'Access Denied. You do not have the required permissions to view the Parent portal.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }
        return true;
    }
}
