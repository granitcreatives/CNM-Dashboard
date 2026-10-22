<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use wpdb;

/**
 * Database Version Manager tracking plugin schema levels in wp_options
 * with verified raw database persistence.
 */
class VersionManager {
    /**
     * Default option key for active DB schema version.
     *
     * @var string
     */
    public const DEFAULT_OPTION_KEY = '_cnm_db_version';

    /**
     * Option key used by this instance.
     *
     * @var string
     */
    protected string $optionKey;

    /**
     * WordPress database abstraction instance.
     *
     * @var wpdb
     */
    protected wpdb $wpdb;

    /**
     * Constructor.
     *
     * @param string    $optionKey Custom option key (useful for test isolation).
     * @param wpdb|null $wpdb
     */
    public function __construct(string $optionKey = self::DEFAULT_OPTION_KEY, ?wpdb $wpdb = null) {
        $this->optionKey = $optionKey;

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
    }

    /**
     * Get the option key being managed.
     *
     * @return string
     */
    public function getOptionKey(): string {
        return $this->optionKey;
    }

    /**
     * Get the currently active schema version from wp_options.
     *
     * @return string
     */
    public function getCurrentVersion(): string {
        $version = get_option($this->optionKey, '0.0.0');
        return is_string($version) ? $version : '0.0.0';
    }

    /**
     * Update the active schema version in wp_options and strictly verify direct database persistence.
     * Evicts WordPress object cache and distinguishes an already-correct value from a failed write.
     *
     * @param string $version
     * @return bool True if target version was verified persisted; false otherwise.
     */
    public function updateVersion(string $version): bool {
        update_option($this->optionKey, $version);

        // Evict from WordPress in-memory caches
        wp_cache_delete($this->optionKey, 'options');
        wp_cache_delete('alloptions', 'options');

        // Query raw database to verify direct persistence
        $persisted = $this->getRawPersistedVersion();

        return ($persisted === $version);
    }

    /**
     * Directly query the MySQL database for the persisted version, bypassing WordPress caches.
     *
     * @return string|null
     */
    public function getRawPersistedVersion(): ?string {
        $table = $this->wpdb->options;
        $val = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1",
            $this->optionKey
        ));
        return is_string($val) ? $val : null;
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
