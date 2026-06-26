<?php
namespace CNM\Dashboard\DTOs;

/**
 * Strongly typed DTO representing the student's study streak progress and freezes left.
 */
class StreakDTO {
    public int $streakCount;
    public bool $isFrozen;
    public int $freezeCardsLeft;
    public string $lastCompletedAt;

    public function __construct(int $streakCount, bool $isFrozen, int $freezeCardsLeft, string $lastCompletedAt) {
        $this->streakCount = $streakCount;
        $this->isFrozen = $isFrozen;
        $this->freezeCardsLeft = $freezeCardsLeft;
        $this->lastCompletedAt = $lastCompletedAt;
    }
}
