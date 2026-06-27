<?php
namespace CNM\Dashboard\Modules\TestManagement\Events;

use CNM\Dashboard\Contracts\EventInterface;

/**
 * Event fired when a new Test record is created.
 */
class TestCreated implements EventInterface {
    protected int $studentId;
    protected array $payload;
    protected int $timestamp;

    /**
     * Constructor.
     *
     * @param int   $studentId Creator user ID.
     * @param array $payload   Test metadata settings.
     */
    public function __construct(int $studentId, array $payload) {
        $this->studentId = $studentId;
        $this->payload = $payload;
        $this->timestamp = time();
    }

    public function getName(): string {
        return 'TestCreated';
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
