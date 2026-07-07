<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing the student's cognitive readiness status.
 */
class ReadinessDTO {
    public int $score;
    public string $status;
    public string $lastCalculatedAt;
    public bool $isCalculated;
    public ?string $displayText;
    public ?string $explanation;

    public function __construct(
        int $score,
        string $status,
        string $lastCalculatedAt,
        bool $isCalculated = true,
        ?string $displayText = null,
        ?string $explanation = null
    ) {
        $this->score = $score;
        $this->status = $status;
        $this->lastCalculatedAt = $lastCalculatedAt;
        $this->isCalculated = $isCalculated;
        $this->displayText = $displayText;
        $this->explanation = $explanation;
    }
}
