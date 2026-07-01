<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\DTOs\DashboardDTO;
use CNM\Dashboard\Database\DashboardRepository;

/**
 * Central orchestrator coordinating data gathering and packaging view models.
 */
class DashboardService {
    protected DashboardAggregator $aggregator;
    protected DashboardAssembler $assembler;
    protected DashboardRepository $repository;

    public function __construct(
        DashboardAggregator $aggregator,
        DashboardAssembler $assembler,
        DashboardRepository $repository
    ) {
        $this->aggregator = $aggregator;
        $this->assembler = $assembler;
        $this->repository = $repository;
    }

    /**
     * Compile aggregator outputs and assemble them into a DashboardDTO.
     *
     * @param int    $userId
     * @param string $userName
     * @param string $userRoleLabel
     * @return DashboardDTO
     */
    public function getStudentDashboardDTO(int $userId, string $userName, string $userRoleLabel): DashboardDTO {
        // Retrieve strongly typed aggregated data
        $aggregated = $this->aggregator->aggregate($userId);

        // Query orchestrator configurations from repository
        $settings = $this->repository->getOrchSettings($userId);

        // Assemble into DTO View Model
        return $this->assembler->assemble($aggregated, $userName, $userRoleLabel, $userId);
    }
}
