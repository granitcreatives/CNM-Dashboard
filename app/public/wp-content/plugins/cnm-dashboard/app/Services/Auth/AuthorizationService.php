<?php
namespace CNM\Dashboard\Services\Auth;

/**
 * Authorization Service
 * 
 * Verifies capabilities and roles for authenticated users.
 */
class AuthorizationService {
    /**
     * The Authentication Manager.
     *
     * @var AuthenticationManager
     */
    protected AuthenticationManager $auth;

    /**
     * Constructor.
     *
     * @param AuthenticationManager $auth
     */
    public function __construct(AuthenticationManager $auth) {
        $this->auth = $auth;
    }

    /**
     * Check if current user has role membership.
     *
     * @param string $role (administrator, student, parent)
     * @return bool
     */
    public function hasRole(string $role): bool {
        $user = $this->auth->user();
        if (!$user) {
            return false;
        }

        // Administrators bypass all role restrictions to enable testing and management
        if (in_array('administrator', $user->roles, true) || current_user_can('manage_options')) {
            return true;
        }

        // Students check: standard role check or view student dashboard check
        if ($role === 'student') {
            return in_array('student', $user->roles, true) || current_user_can('cnm_view_student_dashboard');
        }

        // Parents check: standard role check or view parent dashboard check
        if ($role === 'parent') {
            return in_array('parent', $user->roles, true) || current_user_can('cnm_view_parent_dashboard');
        }

        return in_array($role, $user->roles, true);
    }

    /**
     * Checks if current user has specific capabilities.
     *
     * @param string $capability
     * @return bool
     */
    public function can(string $capability): bool {
        return current_user_can($capability);
    }
}
