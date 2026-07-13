<?php
namespace CNM\Dashboard\DTOs;

/**
 * DTO containing all lock/unlock metrics and data confidence scores.
 * Serve as the single source of truth for UI gating decisions.
 */
class CalibrationStatusDTO {
    public int $confidenceScore;
    public string $confidenceStatus;
    public bool $readinessUnlocked;
    public bool $predictedRankUnlocked;
    public bool $potentialRankUnlocked;
    public int $activeStudyDays;
    public int $testsCompleted;
    public int $focusSessionsCompleted;

    public function __construct(array $data) {
        $this->confidenceScore = (int) ($data['confidenceScore'] ?? 0);
        $this->confidenceStatus = (string) ($data['confidenceStatus'] ?? 'Collecting Data');
        $this->readinessUnlocked = (bool) ($data['readinessUnlocked'] ?? false);
        $this->predictedRankUnlocked = (bool) ($data['predictedRankUnlocked'] ?? false);
        $this->potentialRankUnlocked = (bool) ($data['potentialRankUnlocked'] ?? false);
        $this->activeStudyDays = (int) ($data['activeStudyDays'] ?? 0);
        $this->testsCompleted = (int) ($data['testsCompleted'] ?? 0);
        $this->focusSessionsCompleted = (int) ($data['focusSessionsCompleted'] ?? 0);
    }

    public function toArray(): array {
        return [
            'confidenceScore' => $this->confidenceScore,
            'confidenceStatus' => $this->confidenceStatus,
            'readinessUnlocked' => $this->readinessUnlocked,
            'predictedRankUnlocked' => $this->predictedRankUnlocked,
            'potentialRankUnlocked' => $this->potentialRankUnlocked,
            'activeStudyDays' => $this->activeStudyDays,
            'testsCompleted' => $this->testsCompleted,
            'focusSessionsCompleted' => $this->focusSessionsCompleted,
        ];
    }
}
