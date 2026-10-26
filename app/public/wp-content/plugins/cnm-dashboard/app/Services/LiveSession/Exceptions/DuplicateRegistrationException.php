<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\LiveSession\Exceptions;

use RuntimeException;

class DuplicateRegistrationException extends RuntimeException {
    protected int $sessionId;
    protected int $studentId;

    public function __construct(string $message, int $sessionId = 0, int $studentId = 0) {
        parent::__construct($message, 409);
        $this->sessionId = $sessionId;
        $this->studentId = $studentId;
    }

    public function getSessionId(): int {
        return $this->sessionId;
    }

    public function getStudentId(): int {
        return $this->studentId;
    }
}
