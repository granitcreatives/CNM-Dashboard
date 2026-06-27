<?php
namespace CNM\Dashboard\Modules\TestManagement\Events;

use CNM\Dashboard\Contracts\EventInterface;

/**
 * Event fired when a test record is deleted.
 */
class TestDeleted implements EventInterface {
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
        return 'TestDeleted';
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
