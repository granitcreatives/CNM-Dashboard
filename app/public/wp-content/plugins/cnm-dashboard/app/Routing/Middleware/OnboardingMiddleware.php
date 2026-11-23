<?php
namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;

/**
 * Student Onboarding Check Middleware
 */
class OnboardingMiddleware {
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;

    public function __construct(AuthenticationManager $auth, AuthorizationService $authz) {
        $this->auth = $auth;
        $this->authz = $authz;
    }

    /**
     * Intercept and handle incoming requests.
     *
     * @param array $params
     * @return bool
     */
    public function handle(array $params = []): bool {
        if (!$this->auth->check()) {
            wp_redirect(home_url('/login'));
            exit;
        }

        $userId = $this->auth->id();

        // Check if user is student. If administrator, bypass. If parent, deny.
        if (!$this->authz->hasRole('student')) {
            if ($this->authz->hasRole('parent')) {
                wp_redirect(home_url('/parent'));
                exit;
            }
            wp_die('Access Denied. Onboarding is for Student roles only.', 'Forbidden', ['response' => 403]);
        }

        // If student has already completed onboarding, redirect to dashboard unless in review mode (?review=1)
        $completed = get_user_meta($userId, 'cnm_onboarding_completed', true);
        $isReview = (isset($_GET['review']) && (string) $_GET['review'] === '1') || (isset($_POST['is_review_mode']) && (string) $_POST['is_review_mode'] === '1');
        if ($completed && !$isReview) {
            wp_redirect(home_url('/dashboard'));
            exit;
        }

        return true;
    }
}
