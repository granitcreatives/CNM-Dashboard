<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\DTOs;

/**
 * Data Transfer Object representing a Weakness Node.
 */
class WeaknessDTO {
    public int $nodeId;
    public int $studentId;
    public int $subTopicId;
    public string $subTopicName;
    public int $topicId;
    public string $topicName;
    public int $subjectId;
    public string $subjectName;
    public int $gravity;
    public float $accuracy;
    public string $severity;
    public float $confidenceScore;
    public string $nodeStatus;
    public ?string $lastIncorrectAt;
    public ?string $lastSeenDate;

    /**
     * Constructor.
     *
     * @param array $data Raw database row.
     */
    public function __construct(array $data) {
        $this->nodeId = (int) ($data['node_id'] ?? 0);
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->subTopicId = (int) ($data['sub_topic_id'] ?? 0);
        $this->subTopicName = (string) ($data['sub_topic_name'] ?? '');
        $this->topicId = (int) ($data['topic_id'] ?? 0);
        $this->topicName = (string) ($data['topic_name'] ?? '');
        $this->subjectId = (int) ($data['subject_id'] ?? 0);
        $this->subjectName = (string) ($data['subject_name'] ?? '');
        $this->gravity = (int) ($data['gravity'] ?? 0);
        $this->accuracy = (float) ($data['accuracy'] ?? 0.0);
        $this->severity = (string) ($data['severity'] ?? 'Medium');
        $this->confidenceScore = (float) ($data['confidence_score'] ?? 0.0);
        $this->nodeStatus = (string) ($data['node_status'] ?? 'Active');
        $this->lastIncorrectAt = $data['last_incorrect_at'] ?? null;
        $this->lastSeenDate = $data['last_seen_date'] ?? null;
    }

    /**
     * Convert DTO details to array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'node_id' => $this->nodeId,
            'student_id' => $this->studentId,
            'sub_topic_id' => $this->subTopicId,
            'sub_topic_name' => $this->subTopicName,
            'topic_id' => $this->topicId,
            'topic_name' => $this->topicName,
            'subject_id' => $this->subjectId,
            'subject_name' => $this->subjectName,
            'gravity' => $this->gravity,
            'accuracy' => $this->accuracy,
            'severity' => $this->severity,
            'confidence_score' => $this->confidenceScore,
            'node_status' => $this->nodeStatus,
            'last_incorrect_at' => $this->lastIncorrectAt,
            'last_seen_date' => $this->lastSeenDate,
        ];
    }
}
