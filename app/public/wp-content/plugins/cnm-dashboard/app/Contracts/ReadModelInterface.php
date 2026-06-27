<?php
namespace CNM\Dashboard\Contracts;

/**
 * Read Model Contract.
 *
 * Defines methods to fetch, save, and invalidate pre-calculated diagnostic states.
 */
interface ReadModelInterface {
    /**
     * Retrieve the active state/DTO for a specific student.
     *
     * @param int $studentId
     * @return object|array|null
     */
    public function getActiveState(int $studentId): object|array|null;

    /**
     * Write or update the active state/DTO for a student.
     *
     * @param int          $studentId
     * @param object|array $data
     * @return bool
     */
    public function saveActiveState(int $studentId, object|array $data): bool;

    /**
     * Clear or invalidate the active state for a student.
     *
     * @param int $studentId
     * @return bool
     */
    public function invalidateActiveState(int $studentId): bool;
}
