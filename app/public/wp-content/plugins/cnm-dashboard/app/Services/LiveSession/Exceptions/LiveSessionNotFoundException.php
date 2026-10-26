<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\LiveSession\Exceptions;

use RuntimeException;

class LiveSessionNotFoundException extends RuntimeException {
    protected int $sessionId;

    public function __construct(string $message, int $sessionId = 0) {
        parent::__construct($message, 404);
        $this->sessionId = $sessionId;
    }

    public function getSessionId(): int {
        return $this->sessionId;
    }
}
