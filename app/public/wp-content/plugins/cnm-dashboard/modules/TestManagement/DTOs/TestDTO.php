<?php
namespace CNM\Dashboard\Modules\TestManagement\DTOs;

/**
 * Data Transfer Object for Test definitions.
 */
class TestDTO {
    public int $testId;
    public string $testName;
    public string $testType;
    public string $examType;
    public int $subjectId;
    public int $topicId;
    public int $subTopicId;
    public int $totalQuestions;
    public int $totalScore;

    /**
     * Constructor.
     *
     * @param array $data Raw db row values.
     */
    public function __construct(array $data) {
        $this->testId = (int) ($data['test_id'] ?? 0);
        $this->testName = (string) ($data['test_name'] ?? '');
        $this->testType = (string) ($data['test_type'] ?? '');
        $this->examType = (string) ($data['exam_type'] ?? '');
        $this->subjectId = (int) ($data['subject_id'] ?? 0);
        $this->topicId = (int) ($data['topic_id'] ?? 0);
        $this->subTopicId = (int) ($data['sub_topic_id'] ?? 0);
        $this->totalQuestions = (int) ($data['total_questions'] ?? 0);
        $this->totalScore = (int) ($data['total_score'] ?? 0);
    }

    /**
     * Convert DTO values to array structure.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'test_id' => $this->testId,
            'test_name' => $this->testName,
            'test_type' => $this->testType,
            'exam_type' => $this->examType,
            'subject_id' => $this->subjectId,
            'topic_id' => $this->topicId,
            'sub_topic_id' => $this->subTopicId,
            'total_questions' => $this->totalQuestions,
            'total_score' => $this->totalScore,
        ];
    }
}
