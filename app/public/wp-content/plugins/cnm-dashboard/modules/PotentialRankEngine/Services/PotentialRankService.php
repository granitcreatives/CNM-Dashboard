<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\PotentialRankEngine\Database\PotentialRankRepository;
use CNM\Dashboard\Modules\PotentialRankEngine\DTOs\PotentialRankDTO;
use CNM\Dashboard\Modules\PotentialRankEngine\Events\PotentialRankPredicted;

/**
 * Service coordinating Potential Rank calculations, database persistence, and event cascades.
 */
class PotentialRankService {
    protected PotentialRankRepository $repository;
    protected PotentialRankCalculator $calculator;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param PotentialRankRepository  $repository
     * @param PotentialRankCalculator  $calculator
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(
        PotentialRankRepository $repository,
        PotentialRankCalculator $calculator,
        EventDispatcherInterface $dispatcher
    ) {
        $this->repository = $repository;
        $this->calculator = $calculator;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Retrieve the persisted potential rank state.
     *
     * @param int $studentId
     * @return PotentialRankDTO|null
     */
    public function getPotentialRank(int $studentId): ?PotentialRankDTO {
        if ($studentId <= 0) {
            return new PotentialRankDTO([
                'student_id' => 0,
                'current_predicted_band' => 'Prediction Locked',
                'potential_band' => 'Insufficient Data',
                'improvement_gap' => 0,
                'biggest_unlock_factor' => 'N/A',
                'explanation_narrative' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'potential_score' => 0,
                'potential_tier' => 'Bronze',
                'potential_rank_unlocked' => 0,
                'last_calculated_at' => current_time('mysql'),
            ]);
        }
        $row = $this->repository->getRankState($studentId);
        if (!$row || !isset($row->potential_rank_score)) {
            return null;
        }

        // Expose correct keys matching the DTO mapping
        $data = [
            'student_id' => $studentId,
            'current_predicted_band' => $row->predicted_rank ?? 'Foundation Band (Top 50%+)',
            'potential_band' => $row->potential_rank ?? 'Foundation Band (Top 50%+)',
            'potential_score' => (int) ($row->potential_rank_score ?? 0),
            'potential_tier' => $row->potential_tier ?? 'Bronze',
            'biggest_unlock_factor' => $row->biggest_unlock_factor ?? '',
            'explanation_narrative' => $row->potential_explanation ?? '',
            'improvement_gap' => max(0, (int) ($row->potential_rank_score ?? 0) - (int) ($row->rank_score ?? 0)),
            'potential_rank_unlocked' => (bool) (!empty($row->potential_rank_unlocked)),
            'last_calculated_at' => $row->last_calculated_at ?? '',
        ];

        return new PotentialRankDTO($data);
    }

    /**
     * Run recalculation, save to cnm_rank_states read-model, append to history, and dispatch event.
     *
     * @param int $studentId
     * @return PotentialRankDTO
     */
    public function recalculatePotentialRank(int $studentId): PotentialRankDTO {
        if ($studentId <= 0) {
            return new PotentialRankDTO([
                'student_id' => 0,
                'current_predicted_band' => 'Prediction Locked',
                'potential_band' => 'Insufficient Data',
                'improvement_gap' => 0,
                'biggest_unlock_factor' => 'N/A',
                'explanation_narrative' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'potential_score' => 0,
                'potential_tier' => 'Bronze',
                'last_calculated_at' => current_time('mysql'),
            ]);
        }
        // 1. Calculate values
        $data = $this->calculator->calculate($studentId);

        // 2. Persist to current states read model columns
        $this->repository->savePotentialRankState($studentId, $data);

        // 3. Append to separate potential history table
        $this->repository->appendPotentialRankHistory([
            'student_id' => $studentId,
            'potential_rank' => $data['potential_band'],
            'potential_tier' => $data['potential_tier'],
            'potential_score' => $data['potential_rank_score'],
            'biggest_unlock_factor' => $data['biggest_unlock_factor'],
            'logged_at' => $data['last_calculated_at']
        ]);

        // Form DTO output
        $dtoData = [
            'student_id' => $studentId,
            'current_predicted_band' => $data['current_predicted_band'],
            'potential_band' => $data['potential_band'],
            'potential_score' => $data['potential_rank_score'],
            'potential_tier' => $data['potential_tier'],
            'biggest_unlock_factor' => $data['biggest_unlock_factor'],
            'explanation_narrative' => $data['potential_explanation'],
            'improvement_gap' => $data['improvement_gap'],
            'potential_rank_unlocked' => $data['potential_rank_unlocked'] ?? 0,
            'last_calculated_at' => $data['last_calculated_at'],
        ];
        $dto = new PotentialRankDTO($dtoData);

        // 4. Dispatch domain event
        $this->dispatcher->dispatch(new PotentialRankPredicted($studentId, $dto->toArray()));

        return $dto;
    }
}
