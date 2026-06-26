<?php
namespace CNM\Dashboard\Services\Temp;

use CNM\Dashboard\Contracts\WeaknessRadarServiceInterface;
use CNM\Dashboard\DTOs\WeaknessRadarDTO;

/**
 * Temporary implementation for Weakness Radar Service.
 */
class TempWeaknessRadarService implements WeaknessRadarServiceInterface {
    public function getWeaknesses(int $userId): WeaknessRadarDTO {
        $weaknesses = [
            ['topic_name' => 'Organic Chemistry (Hydrocarbons)', 'score' => 58, 'severity_level' => 'critical'],
            ['topic_name' => 'Physics (Electromagnetism)', 'score' => 71, 'severity_level' => 'warning'],
            ['topic_name' => 'Math (Coordinate Geometry)', 'score' => 82, 'severity_level' => 'notice']
        ];
        return new WeaknessRadarDTO($weaknesses);
    }
}
