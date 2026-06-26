<?php
namespace CNM\Dashboard\Services\Temp;

use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\DTOs\ReadinessDTO;

/**
 * Temporary implementation for Readiness Service.
 */
class TempReadinessService implements ReadinessServiceInterface {
    public function getReadinessSummary(int $userId): ReadinessDTO {
        // Return structured, central temporary values
        return new ReadinessDTO(82, 'optimal', date('Y-m-d H:i:s'));
    }
}
