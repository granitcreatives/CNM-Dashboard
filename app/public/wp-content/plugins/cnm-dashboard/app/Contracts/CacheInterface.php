<?php
namespace CNM\Dashboard\Contracts;

/**
 * Cache Contract.
 *
 * Provides a standardized key-value caching interface.
 */
interface CacheInterface {
    /**
     * Retrieve an item from the cache.
     *
     * @param string $key
     * @param mixed  $default Value to return if the key is not found.
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed;

    /**
     * Save an item to the cache with an expiration time.
     *
     * @param string   $key
     * @param mixed    $value
     * @param int|null $ttl Time-to-live in seconds.
     * @return bool
     */
    public function set(string $key, mixed $value, ?int $ttl = null): bool;

    /**
     * Remove an item from the cache.
     *
     * @param string $key
     * @return bool
     */
    public function delete(string $key): bool;

    /**
     * Clear all items from this cache.
     *
     * @return bool
     */
    public function clear(): bool;
}
