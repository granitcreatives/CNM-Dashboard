<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository;
use CNM\Dashboard\Modules\PredictedRankEngine\DTOs\PredictedRankDTO;
use CNM\Dashboard\Modules\PredictedRankEngine\Events\RankPredicted;

/**
 * Service orchestrating Predicted Rank calculations, read-model updates, and event dispatching.
 */
class PredictedRankService {
    protected PredictedRankRepository $repository;
    protected PredictedRankCalculator $calculator;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param PredictedRankRepository  $repository
     * @param PredictedRankCalculator  $calculator
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(
        PredictedRankRepository $repository,
        PredictedRankCalculator $calculator,
        EventDispatcherInterface $dispatcher
    ) {
        $this->repository = $repository;
        $this->calculator = $calculator;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Get the current persisted rank state.
     *
     * @param int $studentId
     * @return PredictedRankDTO|null
     */
    public function getRank(int $studentId): ?PredictedRankDTO {
        if ($studentId <= 0) {
            return new PredictedRankDTO([
                'student_id' => 0,
                'predicted_rank' => 'Prediction Locked',
                'preparation_tier' => 'Bronze',
                'potential_rank' => 'Insufficient Data',
                'potential_tier' => 'Bronze',
                'progress_percentage' => 0,
                'trajectory' => 'Prediction Locked',
                'strongest_driver' => 'N/A',
                'biggest_rank_risk' => 'No activity data recorded yet',
                'prediction_explanation' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'rank_score' => 0,
                'prediction_confidence' => 'Prediction Locked',
                'predicted_rank_unlocked' => 0,
                'last_calculated_at' => current_time('mysql'),
            ]);
        }
        $row = $this->repository->getRankState($studentId);
        if (!$row) {
            return null;
        }
        return new PredictedRankDTO((array) $row);
    }

    /**
     * Run recalculation, save to cnm_rank_states, append history, and dispatch RankPredicted event.
     *
     * @param int $studentId
     * @return PredictedRankDTO
     */
    public function recalculateRank(int $studentId): PredictedRankDTO {
        if ($studentId <= 0) {
            return new PredictedRankDTO([
                'student_id' => 0,
                'predicted_rank' => 'Prediction Locked',
                'preparation_tier' => 'Bronze',
                'potential_rank' => 'Insufficient Data',
                'potential_tier' => 'Bronze',
                'progress_percentage' => 0,
                'trajectory' => 'Prediction Locked',
                'strongest_driver' => 'N/A',
                'biggest_rank_risk' => 'No activity data recorded yet',
                'prediction_explanation' => 'Complete your first test, focus session, or daily mission to update your RISE Score.',
                'rank_score' => 0,
                'prediction_confidence' => 'Prediction Locked',
                'last_calculated_at' => current_time('mysql'),
            ]);
        }
        // 1. Calculate values
        $data = $this->calculator->calculate($studentId);

        // 2. Persist to current states read model
        $this->repository->saveRankState($data);

        // 3. Append to history log table
        $this->repository->appendRankHistory([
            'student_id' => $studentId,
            'predicted_rank' => $data['predicted_rank'],
            'preparation_tier' => $data['preparation_tier'],
            'prediction_confidence' => $data['prediction_confidence'],
            'logged_at' => $data['last_calculated_at']
        ]);

        $dto = new PredictedRankDTO($data);

        // 4. Dispatch domain event
        $this->dispatcher->dispatch(new RankPredicted($studentId, $dto->toArray()));

        return $dto;
    }
}
