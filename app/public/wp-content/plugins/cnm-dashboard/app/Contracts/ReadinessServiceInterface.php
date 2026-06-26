<?php
namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\DTOs\ReadinessDTO;

/**
 * Service contract for cognitive readiness monitoring.
 */
interface ReadinessServiceInterface {
    /**
     * Retrieve the current readiness status and score for a user.
     *
     * @param int $userId
     * @return ReadinessDTO
     */
    public function getReadinessSummary(int $userId): ReadinessDTO;
}
