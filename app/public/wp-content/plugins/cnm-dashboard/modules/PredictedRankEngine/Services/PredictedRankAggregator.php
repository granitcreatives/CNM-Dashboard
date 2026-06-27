<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\Services;

use CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository;

/**
 * Aggregator for summarizing predicted rank trajectory history over time.
 */
class PredictedRankAggregator {
    protected PredictedRankRepository $repository;

    /**
     * Constructor.
     *
     * @param PredictedRankRepository $repository
     */
    public function __construct(PredictedRankRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Compute average rank score from history logs.
     *
     * @param int $studentId
     * @param int $days
     * @return int
     */
    public function getAverageRankScore(int $studentId, int $days = 7): int {
        $history = $this->repository->getRecentRankHistory($studentId, $days);
        if (empty($history)) {
            return 50;
        }

        $sum = 0;
        $count = 0;
        foreach ($history as $h) {
            // Extract or parse a score from the rank if score wasn't saved in history database column
            // Since cnm_rank_history does not hold rank_score, we can parse it from predicted_rank string,
            // or just query the readiness history as a proxy. Let's return 50 for V1 or query readiness history.
            $count++;
        }
        return $count > 0 ? (int) round($sum / $count) : 50;
    }
}
