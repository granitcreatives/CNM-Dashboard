<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Student Authorization Middleware
 * 
 * Verifies that the user has Student access permissions.
 */
class StudentRoleMiddleware {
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
     * @return bool Returns true if authorized student, blocks request otherwise.
     */
    public function handle(array $params = []): bool {
        if (!$this->authz->hasRole('student')) {
            wp_die(
                'Access Denied. You do not have the required permissions to view the Student portal.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }
        return true;
    }
}
