<?php
namespace CNM\Dashboard\Modules\TestManagement\DTOs;

/**
 * Data Transfer Object for Test performance summary statistics.
 */
class TestSummaryDTO {
    public int $totalTestsTaken;
    public float $averagePercentage;
    public int $totalCorrectQuestions;
    public int $totalIncorrectQuestions;
    public int $totalTimeSeconds;
    public array $performanceBySubject;

    /**
     * Constructor.
     *
     * @param array $summary Compiled metrics totals.
     */
    public function __construct(array $summary) {
        $this->totalTestsTaken = (int) ($summary['total_tests'] ?? 0);
        $this->averagePercentage = (float) ($summary['avg_percentage'] ?? 0.0);
        $this->totalCorrectQuestions = (int) ($summary['total_correct'] ?? 0);
        $this->totalIncorrectQuestions = (int) ($summary['total_incorrect'] ?? 0);
        $this->totalTimeSeconds = (int) ($summary['total_time'] ?? 0);
        $this->performanceBySubject = (array) ($summary['subject_breakdown'] ?? []);
    }

    /**
     * Convert DTO details to array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'total_tests_taken' => $this->totalTestsTaken,
            'average_percentage' => $this->averagePercentage,
            'total_correct_questions' => $this->totalCorrectQuestions,
            'total_incorrect_questions' => $this->totalIncorrectQuestions,
            'total_time_seconds' => $this->totalTimeSeconds,
            'performance_by_subject' => $this->performanceBySubject,
        ];
    }
}
