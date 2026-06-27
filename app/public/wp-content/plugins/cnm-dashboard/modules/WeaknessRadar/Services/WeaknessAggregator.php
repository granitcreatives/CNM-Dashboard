<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\Services;

use CNM\Dashboard\Modules\WeaknessRadar\Database\WeaknessRepository;
use CNM\Dashboard\Modules\WeaknessRadar\DTOs\WeaknessSummaryDTO;

/**
 * Service consolidating and aggregating weakness data counts.
 */
class WeaknessAggregator {
    protected WeaknessRepository $repository;

    /**
     * Constructor.
     *
     * @param WeaknessRepository $repository
     */
    public function __construct(WeaknessRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Aggregate metrics for a student.
     *
     * @param int $studentId
     * @return WeaknessSummaryDTO
     */
    public function aggregate(int $studentId): WeaknessSummaryDTO {
        $stats = $this->repository->getSummaryStats($studentId);
        return new WeaknessSummaryDTO($stats);
    }
}
