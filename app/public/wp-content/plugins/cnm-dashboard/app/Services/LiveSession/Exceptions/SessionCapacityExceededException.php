<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\LiveSession\Exceptions;

use RuntimeException;

class SessionCapacityExceededException extends RuntimeException {
    protected int $sessionId;
    protected int $capacity;

    public function __construct(string $message, int $sessionId = 0, int $capacity = 0) {
        parent::__construct($message, 409);
        $this->sessionId = $sessionId;
        $this->capacity = $capacity;
    }

    public function getSessionId(): int {
        return $this->sessionId;
    }

    public function getCapacity(): int {
        return $this->capacity;
    }
}
