<?php
declare(strict_types=1);

namespace CNM\Dashboard\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Exception representing a version, payload, linked-task, or state conflict
 * in REFOCUS Strategy Sessions v1 (default HTTP 409).
 */
class StrategySessionsConflictException extends RuntimeException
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
        string $errorCode = 'strategy_sessions_conflict',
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
