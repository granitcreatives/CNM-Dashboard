<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\DTOs;

/**
 * Data Transfer Object for transferring readiness evaluation values.
 */
class ReadinessDTO {
    public int $studentId;
    public int $readinessScore;
    public string $readinessState;
    public array $drivingFactors;
    public int $testScoreComponent;
    public int $missionComponent;
    public int $weaknessComponent;
    public int $focusComponent;
    public int $consistencyComponent;
    public int $riseHabitsComponent;
    public int $confidenceScore;
    public string $confidenceStatus;
    public bool $isUnlocked;
    public string $stressLevel;
    public string $biggestStrength;
    public string $biggestRisk;
    public string $readinessExplanation;
    public string $lastCalculatedAt;
    public bool $isCalculated;
    public ?string $displayText;
    public ?string $explanation;

    // Cognitive Readiness Virtual Metrics
    public int $rawCognitiveScore;
    public int $adjustedCognitiveScore;
    public string $cognitiveConfidenceStatus;
    public bool $showNoDataYet;

    /**
     * Constructor.
     *
     * @param array $data Raw data from database or calculation output.
     */
    public function __construct(array $data) {
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->readinessScore = (int) ($data['readiness_score'] ?? 0);
        $this->readinessState = (string) ($data['readiness_state'] ?? 'Building');
        
        $factors = $data['driving_factors'] ?? [];
        if (is_string($factors)) {
            $decoded = json_decode($factors, true);
            $this->drivingFactors = is_array($decoded) ? $decoded : explode(',', $factors);
        } else {
            $this->drivingFactors = (array) $factors;
        }

        $this->testScoreComponent = (int) ($data['test_score_component'] ?? 0);
        $this->missionComponent = (int) ($data['mission_component'] ?? 0);
        $this->weaknessComponent = (int) ($data['weakness_component'] ?? 0);
        $this->focusComponent = (int) ($data['focus_component'] ?? 0);
        $this->consistencyComponent = (int) ($data['consistency_component'] ?? 0);
        $this->riseHabitsComponent = (int) ($data['rise_habits_component'] ?? 0);
        $this->confidenceScore = (int) ($data['confidence_score'] ?? 0);
        $this->confidenceStatus = (string) ($data['confidence_status'] ?? 'Collecting Data');
        $this->isUnlocked = (bool) (!empty($data['is_unlocked']));
        $this->stressLevel = (string) ($data['stress_level'] ?? 'Unknown');
        $this->biggestStrength = (string) ($data['biggest_strength'] ?? '');
        $this->biggestRisk = (string) ($data['biggest_risk'] ?? '');
        $this->readinessExplanation = (string) ($data['readiness_explanation'] ?? '');
        $this->lastCalculatedAt = (string) ($data['last_calculated_at'] ?? '');
        $this->isCalculated = (bool) ($data['is_calculated'] ?? true);
        $this->displayText = $data['display_text'] ?? null;
        $this->explanation = $data['explanation'] ?? null;

        // Map Cognitive parameters dynamically
        $this->rawCognitiveScore = (int) ($data['raw_cognitive_score'] ?? 0);
        $this->adjustedCognitiveScore = (int) ($data['adjusted_cognitive_score'] ?? 0);
        $this->cognitiveConfidenceStatus = (string) ($data['cognitive_confidence_status'] ?? 'Low Confidence Estimate');
        $this->showNoDataYet = (bool) (!empty($data['show_no_data_yet']));
    }

    /**
     * Convert the DTO to a native array representation.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'student_id' => $this->studentId,
            'readiness_score' => $this->readinessScore,
            'readiness_state' => $this->readinessState,
            'driving_factors' => $this->drivingFactors,
            'test_score_component' => $this->testScoreComponent,
            'mission_component' => $this->missionComponent,
            'weakness_component' => $this->weaknessComponent,
            'focus_component' => $this->focusComponent,
            'consistency_component' => $this->consistencyComponent,
            'rise_habits_component' => $this->riseHabitsComponent,
            'confidence_score' => $this->confidenceScore,
            'confidence_status' => $this->confidenceStatus,
            'is_unlocked' => $this->isUnlocked ? 1 : 0,
            'stress_level' => $this->stressLevel,
            'biggest_strength' => $this->biggestStrength,
            'biggest_risk' => $this->biggestRisk,
            'readiness_explanation' => $this->readinessExplanation,
            'last_calculated_at' => $this->lastCalculatedAt,
            'is_calculated' => $this->isCalculated,
            'display_text' => $this->displayText,
            'explanation' => $this->explanation,
            'raw_cognitive_score' => $this->rawCognitiveScore,
            'adjusted_cognitive_score' => $this->adjustedCognitiveScore,
            'cognitive_confidence_status' => $this->cognitiveConfidenceStatus,
            'show_no_data_yet' => $this->showNoDataYet,
        ];
    }
}
