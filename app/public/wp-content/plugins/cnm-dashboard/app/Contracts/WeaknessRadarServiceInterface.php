<?php
namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\DTOs\WeaknessRadarDTO;

/**
 * Service contract for parsing subject category decay nodes.
 */
interface WeaknessRadarServiceInterface {
    /**
     * Retrieve the list of active academic weakness details for a user.
     *
     * @param int $userId
     * @return WeaknessRadarDTO
     */
    public function getWeaknesses(int $userId): WeaknessRadarDTO;
}
