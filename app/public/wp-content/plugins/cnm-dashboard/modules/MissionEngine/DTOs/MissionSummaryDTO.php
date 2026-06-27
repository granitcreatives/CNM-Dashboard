<?php
namespace CNM\Dashboard\Modules\MissionEngine\DTOs;

/**
 * Summary DTO mapping daily completion status.
 */
class MissionSummaryDTO {
    public array $missions;
    public int $dailyCompletionProgress;

    /**
     * Constructor.
     *
     * @param array $missions Array of MissionDTOs.
     * @param int   $progress Completion percentage (0-100).
     */
    public function __construct(array $missions, int $progress) {
        $this->missions = $missions;
        $this->dailyCompletionProgress = $progress;
    }

    /**
     * Convert DTO details to array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'missions' => array_map(fn($m) => $m->toArray(), $this->missions),
            'daily_completion_progress' => $this->dailyCompletionProgress,
        ];
    }
}
