<?php
namespace CNM\Dashboard\Modules\PredictedRankEngine\DTOs;

/**
 * Data Transfer Object for transferring predicted rank and preparation tier state.
 */
class PredictedRankDTO {
    public int $studentId;
    public string $predictedRank;
    public string $preparationTier;
    public string $potentialRank;
    public string $potentialTier;
    public int $progressPercentage;
    public string $trajectory;
    public string $strongestDriver;
    public string $biggestRankRisk;
    public string $predictionExplanation;
    public int $rankScore;
    public string $predictionConfidence;
    public bool $predictedRankUnlocked;
    public string $lastCalculatedAt;

    /**
     * Constructor.
     *
     * @param array $data Raw data array.
     */
    public function __construct(array $data) {
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->predictedRank = (string) ($data['predicted_rank'] ?? 'Foundation Band (Top 50%+)');
        $this->preparationTier = (string) ($data['preparation_tier'] ?? 'Bronze');
        $this->potentialRank = (string) ($data['potential_rank'] ?? 'Foundation Band (Top 50%+)');
        $this->potentialTier = (string) ($data['potential_tier'] ?? 'Bronze');
        $this->progressPercentage = (int) ($data['progress_percentage'] ?? 0);
        $this->trajectory = (string) ($data['trajectory'] ?? 'Stable');
        $this->strongestDriver = (string) ($data['strongest_driver'] ?? '');
        $this->biggestRankRisk = (string) ($data['biggest_rank_risk'] ?? '');
        $this->predictionExplanation = (string) ($data['prediction_explanation'] ?? '');
        $this->rankScore = (int) ($data['rank_score'] ?? 0);
        $this->predictionConfidence = (string) ($data['prediction_confidence'] ?? 'Low');
        $this->predictedRankUnlocked = (bool) (!empty($data['predicted_rank_unlocked']));
        $this->lastCalculatedAt = (string) ($data['last_calculated_at'] ?? '');
    }

    /**
     * Convert DTO to standard array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'student_id' => $this->studentId,
            'predicted_rank' => $this->predictedRank,
            'preparation_tier' => $this->preparationTier,
            'potential_rank' => $this->potentialRank,
            'potential_tier' => $this->potentialTier,
            'progress_percentage' => $this->progressPercentage,
            'trajectory' => $this->trajectory,
            'strongest_driver' => $this->strongestDriver,
            'biggest_rank_risk' => $this->biggestRankRisk,
            'prediction_explanation' => $this->predictionExplanation,
            'rank_score' => $this->rankScore,
            'prediction_confidence' => $this->predictionConfidence,
            'predicted_rank_unlocked' => $this->predictedRankUnlocked ? 1 : 0,
            'last_calculated_at' => $this->lastCalculatedAt,
        ];
    }
}
