<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing the daily study missions completion counts.
 */
class MissionsSummaryDTO {
    public int $completedCount;
    public int $totalCount;
    public array $missionsList;

    public function __construct(int $completedCount, int $totalCount, array $missionsList = []) {
        $this->completedCount = $completedCount;
        $this->totalCount = $totalCount;
        $this->missionsList = $missionsList;
    }
}
