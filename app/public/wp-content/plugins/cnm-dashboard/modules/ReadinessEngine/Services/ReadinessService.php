<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository;
use CNM\Dashboard\Modules\ReadinessEngine\DTOs\ReadinessDTO;
use CNM\Dashboard\Modules\ReadinessEngine\Events\ReadinessRecalculated;

/**
 * Orchestrating service for readiness calculations and read-model updates.
 */
class ReadinessService {
    protected ReadinessRepository $repository;
    protected ReadinessCalculator $calculator;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param ReadinessRepository      $repository
     * @param ReadinessCalculator      $calculator
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(
        ReadinessRepository $repository,
        ReadinessCalculator $calculator,
        EventDispatcherInterface $dispatcher
    ) {
        $this->repository = $repository;
        $this->calculator = $calculator;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Get the student's current persisted readiness state.
     *
     * @param int $studentId
     * @return ReadinessDTO|null
     */
    public function getReadiness(int $studentId): ?ReadinessDTO {
        $row = $this->repository->getReadinessState($studentId);
        if (!$row) {
            return null;
        }
        return new ReadinessDTO((array) $row);
    }

    /**
     * Recalculate readiness state, persist it, append to history, and dispatch events.
     *
     * @param int $studentId
     * @return ReadinessDTO
     */
    public function recalculateReadiness(int $studentId): ReadinessDTO {
        // 1. Calculate components and overall score
        $data = $this->calculator->calculate($studentId);

        // 2. Persist the current readiness state read-model
        $stateSaved = $this->repository->saveReadinessState($data);

        // 3. Append-Only History log
        $this->repository->appendReadinessHistory([
            'student_id' => $studentId,
            'readiness_score' => $data['readiness_score'],
            'logged_at' => $data['last_calculated_at']
        ]);

        $dto = new ReadinessDTO($data);

        // 4. Dispatch domain event
        $this->dispatcher->dispatch(new ReadinessRecalculated($studentId, $dto->toArray()));

        return $dto;
    }
}
