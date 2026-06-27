<?php
namespace CNM\Dashboard\Modules\MissionEngine\DTOs;

/**
 * Data Transfer Object representing a Daily Mission.
 */
class MissionDTO {
    public int $studentId;
    public int $missionSlot;
    public string $missionTitle;
    public string $description;
    public string $missionCategory;
    public string $missionStatus;
    public bool $isCompleted;
    public string $assignedDate;

    /**
     * Constructor.
     *
     * @param array $data Raw database row.
     */
    public function __construct(array $data) {
        $this->studentId = (int) ($data['student_id'] ?? 0);
        $this->missionSlot = (int) ($data['mission_slot'] ?? 0);
        $this->missionTitle = (string) ($data['mission_title'] ?? '');
        $this->description = (string) ($data['description'] ?? '');
        $this->missionCategory = (string) ($data['mission_category'] ?? 'HABIT');
        $this->missionStatus = (string) ($data['mission_status'] ?? 'Pending');
        $this->isCompleted = (bool) ($data['is_completed'] ?? false);
        $this->assignedDate = (string) ($data['assigned_date'] ?? '');
    }

    /**
     * Convert DTO details to array.
     *
     * @return array
     */
    public function toArray(): array {
        return [
            'student_id' => $this->studentId,
            'mission_slot' => $this->missionSlot,
            'mission_title' => $this->missionTitle,
            'description' => $this->description,
            'mission_category' => $this->missionCategory,
            'mission_status' => $this->missionStatus,
            'is_completed' => $this->isCompleted,
            'assigned_date' => $this->assignedDate,
        ];
    }
}
