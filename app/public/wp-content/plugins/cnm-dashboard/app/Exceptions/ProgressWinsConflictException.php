<?php
declare(strict_types=1);

namespace CNM\Dashboard\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Exception representing an optimistic concurrency (`version`), action-payload,
 * ownership, or source-state conflict in REFOCUS Progress & Wins v1 (default HTTP 409).
 */
class ProgressWinsConflictException extends RuntimeException
{
    protected string $errorCode;
    protected int $httpStatus;
    /** @var array<string, mixed> */
    protected array $contextData;

    /**
     * @param array<string, mixed> $contextData
     */
    public function __construct(
        string $message,
        string $errorCode = 'progress_wins_conflict',
        int $httpStatus = 409,
        array $contextData = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->contextData = $contextData;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContextData(): array
    {
        return $this->contextData;
    }
}
