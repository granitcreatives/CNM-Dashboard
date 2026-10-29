<?php
declare(strict_types=1);

namespace CNM\Dashboard\Routing\Middleware;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;

/**
 * Mentor / Tutor Workspace Authorization Middleware
 *
 * Verifies that the authenticated user holds an eligible mentor or tutor role/capability.
 * Note: Student-level data retrieval and feedback submission additionally enforce
 * explicit student-to-mentor assignment (`cnm_assigned_mentor_id`) server-side.
 */
class MentorRoleMiddleware {
    protected AuthorizationService $authz;

    public function __construct(?AuthorizationService $authz = null) {
        $this->authz = $authz ?? cnm_app(AuthorizationService::class);
    }

    public function handle(array $params = []): bool {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $user = wp_get_current_user();
        if (!OnboardingJourneyService::isEligibleMentor($user)) {
            wp_die(
                'Access Denied. You do not have the required permissions to view the Mentoring Workspace.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        return true;
    }
}
