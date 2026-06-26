<?php
namespace CNM\Dashboard\Database;

/**
 * Repository managing general dashboard preferences, keeping feature data isolated.
 */
class DashboardRepository {
    /**
     * Get user dashboard preferences/settings.
     *
     * @param int $userId
     * @return array
     */
    public function getOrchSettings(int $userId): array {
        $settings = get_user_meta($userId, '_cnm_dashboard_settings', true);
        return is_array($settings) ? $settings : [];
    }

    /**
     * Update user dashboard preferences/settings.
     *
     * @param int   $userId
     * @param array $settings
     * @return bool
     */
    public function saveOrchSettings(int $userId, array $settings): bool {
        return (bool) update_user_meta($userId, '_cnm_dashboard_settings', $settings);
    }
}
