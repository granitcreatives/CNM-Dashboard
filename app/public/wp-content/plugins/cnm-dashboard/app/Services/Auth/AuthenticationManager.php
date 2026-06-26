<?php
namespace CNM\Dashboard\Services\Auth;

use WP_User;

/**
 * Authentication Manager
 * 
 * Accessor wrapper reusing the WordPress native authentication state.
 */
class AuthenticationManager {
    /**
     * Check if user is authenticated.
     *
     * @return bool
     */
    public function check(): bool {
        return is_user_logged_in();
    }

    /**
     * Retrieve the current logged-in user object.
     *
     * @return WP_User|null
     */
    public function user(): ?WP_User {
        if (!$this->check()) {
            return null;
        }
        $user = wp_get_current_user();
        return ($user instanceof WP_User) ? $user : null;
    }

    /**
     * Get current logged-in user's database ID.
     *
     * @return int
     */
    public function id(): int {
        return (int) get_current_user_id();
    }

    /**
     * Execute session validation checks (detecting locks/bans).
     *
     * @return bool
     */
    public function validateSession(): bool {
        if (!$this->check()) {
            return false;
        }
        
        $user = $this->user();
        if ($user === null || empty($user->ID)) {
            return false;
        }

        // Future session validations (e.g. tracking suspended meta values) can be declared here.
        return true;
    }
}
