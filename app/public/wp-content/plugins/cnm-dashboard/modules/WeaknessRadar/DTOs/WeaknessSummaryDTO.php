<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\DTOs;

/**
 * Data Transfer Object for Weakness performance summaries.
 */
class WeaknessSummaryDTO {
    public int $totalActive;
    public int $totalImproving;
    public int $totalResolved;
    public array $bySubjectBreakdown;

    /**
     * Constructor.
     *
     * @param array $summary Summary counts.
     */
    public function __construct(array $summary) {
        $this->totalActive = (int) ($summary['total_active'] ?? 0);
        $this->totalImproving = (int) ($summary['total_improving'] ?? 0);
        $this->totalResolved = (int) ($summary['total_resolved'] ?? 0);
        $this->bySubjectBreakdown = (array) ($summary['subject_breakdown'] ?? []);
    }

    /**
     * Convert DTO details to array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'total_active' => $this->totalActive,
            'total_improving' => $this->totalImproving,
            'total_resolved' => $this->totalResolved,
            'by_subject_breakdown' => $this->bySubjectBreakdown,
        ];
    }
}
