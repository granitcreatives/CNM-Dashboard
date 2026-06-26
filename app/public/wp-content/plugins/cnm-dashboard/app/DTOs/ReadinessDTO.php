<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing the student's cognitive readiness status.
 */
class ReadinessDTO {
    public int $score;
    public string $status;
    public string $lastCalculatedAt;

    public function __construct(int $score, string $status, string $lastCalculatedAt) {
        $this->score = $score;
        $this->status = $status;
        $this->lastCalculatedAt = $lastCalculatedAt;
    }
}
