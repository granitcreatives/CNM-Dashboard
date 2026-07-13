<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\DTOs;

/**
 * Data Transfer Object for Potential Rank performance.
 */
class PotentialRankDTO {
    public int $studentId;
    public string $currentPredictedBand;
    public string $potentialBand;
    public int $improvementGap;
    public string $biggestUnlockFactor;
    public string $explanationNarrative;
    public int $potentialScore;
    public string $potentialTier;
    public bool $potentialRankUnlocked;
    public string $lastCalculatedAt;

    /**
     * Constructor.
     *
     * @param array $data Raw data array.
     */
    public function __construct(array $data) {
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->currentPredictedBand = (string) ($data['current_predicted_band'] ?? 'Foundation Band (Top 50%+)');
        $this->potentialBand = (string) ($data['potential_band'] ?? 'Foundation Band (Top 50%+)');
        $this->improvementGap = (int) ($data['improvement_gap'] ?? 0);
        $this->biggestUnlockFactor = (string) ($data['biggest_unlock_factor'] ?? '');
        $this->explanationNarrative = (string) ($data['explanation_narrative'] ?? '');
        $this->potentialScore = (int) ($data['potential_score'] ?? 0);
        $this->potentialTier = (string) ($data['potential_tier'] ?? 'Bronze');
        $this->potentialRankUnlocked = (bool) (!empty($data['potential_rank_unlocked']));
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
            'current_predicted_band' => $this->currentPredictedBand,
            'potential_band' => $this->potentialBand,
            'improvement_gap' => $this->improvementGap,
            'biggest_unlock_factor' => $this->biggestUnlockFactor,
            'explanation_narrative' => $this->explanationNarrative,
            'potential_score' => $this->potentialScore,
            'potential_tier' => $this->potentialTier,
            'potential_rank_unlocked' => $this->potentialRankUnlocked ? 1 : 0,
            'last_calculated_at' => $this->lastCalculatedAt,
        ];
    }
}
