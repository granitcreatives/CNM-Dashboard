<?php
namespace CNM\Dashboard\Contracts;

/**
 * Base Repository Contract.
 *
 * Defines the standard read/write interface for logical entities.
 */
interface RepositoryInterface {
    /**
     * Find a record by primary ID.
     *
     * @param int $id
     * @return object|null
     */
    public function find(int $id): ?object;

    /**
     * Get all records, optionally filtered.
     *
     * @param array $criteria Key-value pairs for filtering.
     * @return array
     */
    public function get(array $criteria = []): array;

    /**
     * Insert a new record.
     *
     * @param array $data Column-value data mapping.
     * @return int|bool The insert ID on success, false on failure.
     */
    public function insert(array $data): int|bool;

    /**
     * Update an existing record.
     *
     * @param int   $id The primary record ID.
     * @param array $data Column-value updates.
     * @return bool
     */
    public function update(int $id, array $data): bool;

    /**
     * Delete a record by ID.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool;
}
