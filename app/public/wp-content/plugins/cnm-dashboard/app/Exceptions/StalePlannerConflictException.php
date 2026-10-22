<?php
namespace CNM\Dashboard\Exceptions;

use Exception;

/**
 * Exception thrown when a stale planner write is detected.
 * Returned with HTTP 409 Conflict.
 */
class StalePlannerConflictException extends Exception {
    protected ?int $currentRevision;
    protected ?int $expectedRevision;
    protected array $currentData;
    protected array $staleData;

    public function __construct(
        string $message,
        int $code = 409,
        ?int $currentRevision = null,
        ?int $expectedRevision = null,
        array $currentData = [],
        array $staleData = [],
        ?Exception $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->currentRevision = $currentRevision;
        $this->expectedRevision = $expectedRevision;
        $this->currentData = $currentData;
        $this->staleData = $staleData;
    }

    public function getCurrentRevision(): ?int {
        return $this->currentRevision;
    }

    public function getExpectedRevision(): ?int {
        return $this->expectedRevision;
    }

    public function getCurrentData(): array {
        return $this->currentData;
    }

    public function getStaleData(): array {
        return $this->staleData;
    }
}
