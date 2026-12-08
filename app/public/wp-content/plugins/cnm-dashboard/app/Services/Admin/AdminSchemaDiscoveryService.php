<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Admin;

/**
 * Caches `SHOW TABLES LIKE '{$prefix}cnm_%'` discovery across admin requests
 * so repeated table-existence checks incur zero metadata query overhead.
 */
class AdminSchemaDiscoveryService
{
    public const TRANSIENT_KEY_PREFIX = 'cnm_admin_discovered_tables_v1_';
    public const TTL_SECONDS = 300;

    /** @var array<string, array<string, bool>> */
    protected static array $requestCache = [];

    /**
     * Return a map of existing `{$wpdb->prefix}cnm_*` table names (`[tableName => true]`).
     *
     * @param \wpdb $wpdb
     * @param bool  $forceRefresh
     * @return array<string, bool>
     */
    public function getExistingCnmTables(\wpdb $wpdb, bool $forceRefresh = false): array
    {
        $schemaVer = function_exists('get_option') ? (string) get_option('_cnm_db_version', '0') : '0';
        $cacheKey = self::TRANSIENT_KEY_PREFIX . md5($wpdb->prefix . '|' . $schemaVer);

        if (!$forceRefresh && isset(self::$requestCache[$cacheKey])) {
            return self::$requestCache[$cacheKey];
        }

        if (!$forceRefresh && function_exists('get_transient')) {
            $cached = get_transient($cacheKey);
            if (is_array($cached) && !empty($cached)) {
                self::$requestCache[$cacheKey] = $cached;
                return $cached;
            }
        }

        $cnmLike = $wpdb->esc_like($wpdb->prefix . 'cnm_') . '%';
        $foundTables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $cnmLike)) ?: [];
        $map = array_fill_keys($foundTables, true);

        self::$requestCache[$cacheKey] = $map;
        if (function_exists('set_transient') && !empty($map)) {
            set_transient($cacheKey, $map, self::TTL_SECONDS);
        }

        return $map;
    }

    /**
     * Invalidate both in-request and transient table discovery caches.
     */
    public function invalidateCache(?\wpdb $wpdb = null): void
    {
        self::$requestCache = [];
        if ($wpdb === null) {
            global $wpdb;
        }
        if ($wpdb instanceof \wpdb && function_exists('delete_transient')) {
            $schemaVer = function_exists('get_option') ? (string) get_option('_cnm_db_version', '0') : '0';
            $cacheKey = self::TRANSIENT_KEY_PREFIX . md5($wpdb->prefix . '|' . $schemaVer);
            delete_transient($cacheKey);
        }
    }
}
