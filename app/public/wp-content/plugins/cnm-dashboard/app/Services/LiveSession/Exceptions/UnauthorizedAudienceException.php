<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\LiveSession\Exceptions;

use RuntimeException;

class UnauthorizedAudienceException extends RuntimeException {
    protected int $studentId;
    protected int $sessionId;
    protected string $reason;

    public function __construct(string $message, int $studentId = 0, int $sessionId = 0, string $reason = 'unentitled') {
        parent::__construct($message, 403);
        $this->studentId = $studentId;
        $this->sessionId = $sessionId;
        $this->reason = $reason;
    }

    public function getStudentId(): int {
        return $this->studentId;
    }

    public function getSessionId(): int {
        return $this->sessionId;
    }

    public function getReason(): string {
        return $this->reason;
    }
}
