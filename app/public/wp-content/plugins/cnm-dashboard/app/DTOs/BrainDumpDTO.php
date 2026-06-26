<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing the mental brain dumping stats.
 */
class BrainDumpDTO {
    public string $lastCompletedAt;
    public int $countToday;

    public function __construct(string $lastCompletedAt, int $countToday) {
        $this->lastCompletedAt = $lastCompletedAt;
        $this->countToday = $countToday;
    }
}
