<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\DTOs\ReadinessDTO;

/**
 * Real database-driven implementation for Readiness Service.
 */
class ReadinessService implements ReadinessServiceInterface {
    /**
     * Retrieve the readiness summary for a student.
     *
     * @param int $userId
     * @return ReadinessDTO
     */
    public function getReadinessSummary(int $userId): ReadinessDTO {
        $moduleService = cnm_app(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
        $readiness = $moduleService->getReadiness($userId);
        
        if ($readiness) {
            return new ReadinessDTO(
                (int) $readiness->readinessScore,
                (string) $readiness->readinessState,
                (string) $readiness->lastCalculatedAt
            );
        } else {
            // Trigger recalculation if no record exists to initialize it
            $recalculated = $moduleService->recalculateReadiness($userId);
            return new ReadinessDTO(
                (int) $recalculated->readinessScore,
                (string) $recalculated->readinessState,
                (string) $recalculated->lastCalculatedAt
            );
        }
    }
}
