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
        $allowedProducts = [];
        foreach ($args as $rawArg) {
            foreach (explode(',', (string) $rawArg) as $piece) {
                $clean = sanitize_text_field(trim($piece));
                if ($clean !== '') {
                    $allowedProducts[] = $clean;
                }
            }
        }
        if (empty($allowedProducts)) {
            return true;
        }

        foreach ($allowedProducts as $product) {
            if ($this->authz->hasProductAccess($product)) {
                return true;
            }
        }

        $moduleLabel = implode(' or ', array_map('strtoupper', array_values(array_unique($allowedProducts))));
        wp_die(
            'Access Denied. You do not have the required product permissions to view the ' . $moduleLabel . ' module.',
            'Access Denied',
            ['response' => 403]
        );
        return false;
    }
}
