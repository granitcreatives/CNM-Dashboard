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
     * Check if the given (or current) user account has been administratively disabled.
     *
     * @param int|null $userId
     * @return bool
     */
    public function isAccountDisabled(?int $userId = null): bool {
        $targetId = $userId ?? $this->id();
        if ($targetId <= 0) {
            return false;
        }
        return (bool) get_user_meta($targetId, 'cnm_account_disabled', true);
    }

    /**
     * Execute session validation checks (detecting locks/bans/disabled accounts).
     *
     * @return bool
     */
    public function validateSession(): bool {
        if (!is_user_logged_in()) {
            return false;
        }

        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return false;
        }

        $user = $this->user();
        if ($user === null || empty($user->ID)) {
            return false;
        }

        if (get_user_meta($userId, 'cnm_account_disabled', true)) {
            return false;
        }

        return true;
    }
}
