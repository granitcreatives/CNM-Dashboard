<?php
namespace CNM\Dashboard\Modules\MissionEngine\Events;

use CNM\Dashboard\Contracts\EventInterface;

/**
 * Event dispatched when a student's daily mission expires at end-of-day.
 */
class MissionExpired implements EventInterface {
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
        return 'MissionExpired';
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
