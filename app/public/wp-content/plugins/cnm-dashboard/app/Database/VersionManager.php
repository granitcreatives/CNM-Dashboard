<?php
namespace CNM\Dashboard\Database;

/**
 * Database Version Manager tracking plugin schema levels in wp_options.
 */
class VersionManager {
    /**
     * Option key for active DB schema version.
     *
     * @var string
     */
    protected const OPTION_KEY = '_cnm_db_version';

    /**
     * Get the currently active schema version from wp_options.
     *
     * @return string
     */
    public function getCurrentVersion(): string {
        $version = get_option(self::OPTION_KEY, '0.0.0');
        return is_string($version) ? $version : '0.0.0';
    }

    /**
     * Update the active schema version in wp_options.
     *
     * @param string $version
     * @return bool
     */
    public function updateVersion(string $version): bool {
        return update_option(self::OPTION_KEY, $version);
    }

    /**
     * Check if a database schema upgrade is required.
     *
     * @param string $targetVersion
     * @return bool
     */
    public function needsUpgrade(string $targetVersion): bool {
        return version_compare($this->getCurrentVersion(), $targetVersion, '<');
    }
}
