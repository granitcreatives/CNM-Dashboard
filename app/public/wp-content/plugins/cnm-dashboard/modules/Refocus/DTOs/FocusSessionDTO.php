<?php
namespace CNM\Dashboard\Modules\Refocus\DTOs;

/**
 * Data Transfer Object representing a timed study / focus session.
 */
class FocusSessionDTO {
    public int $sessionId;
    public int $studentId;
    public int $subjectId;
    public int $topicId;
    public int $subTopicId;
    public int $durationSeconds;
    public int $plannedDurationSeconds;
    public int $pauseCount;
    public int $distractionCount;
    public float $focusRatio;
    public ?int $selfRating = null;
    public bool $isRated = false;
    public string $completedAt;
    public bool $isManual;
    public string $notes;
    public string $subjectName;
    public string $topicName;
    public string $subTopicName;

    /**
     * Constructor.
     *
     * @param array $data Raw database row data.
     */
    public function __construct(array $data) {
        $this->sessionId = (int) ($data['session_id'] ?? 0);
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->subjectId = (int) ($data['subject_id'] ?? 0);
        $this->topicId = (int) ($data['topic_id'] ?? 0);
        $this->subTopicId = (int) ($data['sub_topic_id'] ?? 0);
        $this->durationSeconds = (int) ($data['duration_seconds'] ?? 0);
        $this->plannedDurationSeconds = (int) ($data['planned_duration_seconds'] ?? 0);
        $this->pauseCount = (int) ($data['pause_count'] ?? 0);
        $this->distractionCount = (int) ($data['distraction_count'] ?? 0);
        $this->focusRatio = (float) ($data['focus_ratio'] ?? 0.0);
        $rawRating = $data['self_rating'] ?? null;
        if ($rawRating === null || $rawRating === '') {
            $this->selfRating = null;
        } else {
            $parsedRating = (int) $rawRating;
            $this->selfRating = ($parsedRating >= 1 && $parsedRating <= 5) ? $parsedRating : null;
        }
        $this->isRated = $this->selfRating !== null;
        $this->completedAt = (string) ($data['completed_at'] ?? '');
        $this->isManual = (bool) ($data['is_manual'] ?? false);
        $this->notes = (string) ($data['notes'] ?? '');
        $this->subjectName = (string) ($data['subject_name'] ?? '');
        $this->topicName = (string) ($data['topic_name'] ?? '');
        $this->subTopicName = (string) ($data['sub_topic_name'] ?? '');
    }

    /**
     * Convert DTO values to array format.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'session_id' => $this->sessionId,
            'student_id' => $this->studentId,
            'subject_id' => $this->subjectId,
            'topic_id' => $this->topicId,
            'sub_topic_id' => $this->subTopicId,
            'duration_seconds' => $this->durationSeconds,
            'planned_duration_seconds' => $this->plannedDurationSeconds,
            'pause_count' => $this->pauseCount,
            'distraction_count' => $this->distractionCount,
            'focus_ratio' => $this->focusRatio,
            'self_rating' => $this->selfRating,
            'is_rated' => $this->isRated,
            'completed_at' => $this->completedAt,
            'is_manual' => $this->isManual,
            'notes' => $this->notes,
            'subject_name' => $this->subjectName,
            'topic_name' => $this->topicName,
            'sub_topic_name' => $this->subTopicName,
        ];
    }
}
