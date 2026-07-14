<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\WeaknessRadarServiceInterface;
use CNM\Dashboard\DTOs\WeaknessRadarDTO;

/**
 * Real database-driven implementation for Weakness Radar Service.
 */
class WeaknessRadarService implements WeaknessRadarServiceInterface {
    /**
     * Retrieve active student weaknesses.
     *
     * @param int $userId
     * @return WeaknessRadarDTO
     */
    public function getWeaknesses(int $userId): WeaknessRadarDTO {
        $moduleService = cnm_app(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);
        $weaknesses = $moduleService->getStudentWeaknesses($userId, ['status' => ['Active', 'Improving']]);
        
        $weaknessList = [];
        foreach ($weaknesses as $w) {
            $weaknessList[] = [
                'topic_name' => $w->subTopicName,
                'score' => (int) $w->accuracy,
                'severity_level' => strtolower($w->severity),
                'gravity' => (int) $w->gravity
            ];
        }
        
        return new WeaknessRadarDTO($weaknessList);
    }
}
