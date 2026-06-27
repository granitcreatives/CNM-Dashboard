<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\Events;

use CNM\Dashboard\Contracts\EventInterface;

/**
 * Event dispatched when a student's potential rank calculation is completed.
 */
class PotentialRankPredicted implements EventInterface {
    protected int $studentId;
    protected array $payload;
    protected int $timestamp;

    /**
     * Constructor.
     *
     * @param int   $studentId
     * @param array $payload
     */
    public function __construct(int $studentId, array $payload) {
        $this->studentId = $studentId;
        $this->payload = $payload;
        $this->timestamp = time();
    }

    public function getName(): string {
        return 'PotentialRankPredicted';
    }

    public function getStudentId(): int {
        return $this->studentId;
    }

    public function getPayload(): array {
        return $this->payload;
    }

    public function getTimestamp(): int {
        return $this->timestamp;
    }
}
