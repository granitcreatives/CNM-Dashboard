<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Product Access Authorization Middleware
 * 
 * Verifies that the user has the required product permissions.
 */
class ProductAccessMiddleware {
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
     * @param array $args
     * @return bool Returns true if authorized, blocks request otherwise.
     */
    public function handle(array $params = [], array $args = []): bool {
        $product = isset($args[0]) ? sanitize_text_field($args[0]) : '';
        if (empty($product)) {
            return true;
        }

        if (!$this->authz->hasProductAccess($product)) {
            wp_die(
                'Access Denied. You do not have the required product permissions to view the ' . strtoupper($product) . ' module.',
                'Access Denied',
                ['response' => 403]
            );
        }
        return true;
    }
}
