<?php
namespace CNM\Dashboard\App\Cache;

use CNM\Dashboard\Contracts\CacheInterface;

/**
 * Cache implementation using WordPress Object Cache / Transients.
 */
class TransientCache implements CacheInterface {
    /**
     * Key prefix to prevent collisions.
     *
     * @var string
     */
    protected string $prefix = 'cnm_';

    /**
     * Get a prefixed key.
     *
     * @param string $key
     * @return string
     */
    protected function getPrefixedKey(string $key): string {
        return $this->prefix . $key;
    }

    /**
     * Retrieve an item from the cache.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed {
        $prefixedKey = $this->getPrefixedKey($key);
        $value = get_transient($prefixedKey);
        
        return $value !== false ? $value : $default;
    }

    /**
     * Save an item to the cache with an expiration time.
     *
     * @param string   $key
     * @param mixed    $value
     * @param int|null $ttl Time-to-live in seconds.
     * @return bool
     */
    public function set(string $key, mixed $value, ?int $ttl = null): bool {
        $prefixedKey = $this->getPrefixedKey($key);
        $ttl = $ttl ?? DAY_IN_SECONDS; // Default to 1 day if not specified

        return set_transient($prefixedKey, $value, $ttl);
    }

    /**
     * Remove an item from the cache.
     *
     * @param string $key
     * @return bool
     */
    public function delete(string $key): bool {
        $prefixedKey = $this->getPrefixedKey($key);
        return delete_transient($prefixedKey);
    }

    /**
     * Clear the cache.
     *
     * @return bool
     */
    public function clear(): bool {
        global $wpdb;
        $result = $wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cnm_%' OR option_name LIKE '_transient_timeout_cnm_%'"
        );
        return $result !== false;
    }
}
