<?php
namespace CNM\Dashboard\Contracts;

use CNM\Dashboard\DTOs\MissionsSummaryDTO;
use CNM\Dashboard\DTOs\StreakDTO;

/**
 * Service contract for daily mission scheduling and habits tracking.
 */
interface MissionServiceInterface {
    /**
     * Retrieve the daily missions checklists progress metrics.
     *
     * @param int $userId
     * @return MissionsSummaryDTO
     */
    public function getMissionsSummary(int $userId): MissionsSummaryDTO;

    /**
     * Retrieve the user's study streak metrics.
     *
     * @param int $userId
     * @return StreakDTO
     */
    public function getStreakSummary(int $userId): StreakDTO;
}
