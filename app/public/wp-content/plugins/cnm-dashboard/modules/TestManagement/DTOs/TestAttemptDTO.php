<?php
namespace CNM\Dashboard\Modules\TestManagement\DTOs;

/**
 * Data Transfer Object for Test Attempts (Score sheets).
 */
class TestAttemptDTO {
    public int $scoreId;
    public int $studentId;
    public int $testId;
    public string $testName;
    public string $testType;
    public string $examType;
    public int $subjectId;
    public int $topicId;
    public int $subTopicId;
    public int $correctCount;
    public int $incorrectCount;
    public int $unattemptedCount;
    public float $scoreObtained;
    public float $scorePercentage;
    public int $timeTakenSeconds;
    public string $attemptDate;
    public array $incorrectSubTopics;
    public string $testSource;
    public string $submittedAt;

    /**
     * Constructor.
     *
     * @param array $data Raw attempt dataset fields.
     */
    public function __construct(array $data) {
        $this->scoreId = (int) ($data['score_id'] ?? 0);
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->testId = (int) ($data['test_id'] ?? 0);
        $this->testName = (string) ($data['test_name'] ?? '');
        $this->testType = (string) ($data['test_type'] ?? '');
        $this->examType = (string) ($data['exam_type'] ?? '');
        $this->subjectId = (int) ($data['subject_id'] ?? 0);
        $this->topicId = (int) ($data['topic_id'] ?? 0);
        $this->subTopicId = (int) ($data['sub_topic_id'] ?? 0);
        $this->correctCount = (int) ($data['correct_count'] ?? 0);
        $this->incorrectCount = (int) ($data['incorrect_count'] ?? 0);
        $this->unattemptedCount = (int) ($data['unattempted_count'] ?? 0);
        $this->scoreObtained = (float) ($data['score_obtained'] ?? 0.0);
        $this->scorePercentage = (float) ($data['score_percentage'] ?? 0.0);
        $this->timeTakenSeconds = (int) ($data['time_taken_seconds'] ?? 0);
        $this->attemptDate = (string) ($data['attempt_date'] ?? '');
        $this->testSource = (string) ($data['test_source'] ?? 'Custom');
        
        $incorrect = $data['incorrect_sub_topics'] ?? '';
        if (is_array($incorrect)) {
            $this->incorrectSubTopics = $incorrect;
        } else {
            $decoded = json_decode($incorrect, true);
            $this->incorrectSubTopics = is_array($decoded) ? $decoded : [];
        }
        
        $this->submittedAt = (string) ($data['submitted_at'] ?? '');
    }

    /**
     * Convert DTO details to clean array payload.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'score_id' => $this->scoreId,
            'student_id' => $this->studentId,
            'test_id' => $this->testId,
            'test_name' => $this->testName,
            'test_type' => $this->testType,
            'exam_type' => $this->examType,
            'subject_id' => $this->subjectId,
            'topic_id' => $this->topicId,
            'sub_topic_id' => $this->subTopicId,
            'correct_count' => $this->correctCount,
            'incorrect_count' => $this->incorrectCount,
            'unattempted_count' => $this->unattemptedCount,
            'score_obtained' => $this->scoreObtained,
            'score_percentage' => $this->scorePercentage,
            'time_taken_seconds' => $this->timeTakenSeconds,
            'attempt_date' => $this->attemptDate,
            'test_source' => $this->testSource,
            'incorrect_sub_topics' => $this->incorrectSubTopics,
            'submitted_at' => $this->submittedAt,
        ];
    }
}
