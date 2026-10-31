<?php
declare(strict_types=1);

namespace CNM\Dashboard\Exceptions;

use RuntimeException;

/**
 * Thrown when a Focus Block mutation conflicts with authoritative server state:
 * - Stale `expected_revision`
 * - Overlapping active / unsaved ended session on start
 * - Non-controlling second tab attempting mutation without claiming control
 * - Modified final-save draft submitted after original finalisation already committed
 */
class FocusSessionConflictException extends RuntimeException
{
    protected string $errorCode;
    /** @var array<string, mixed> */
    protected array $contextData;

    /**
     * @param array<string, mixed> $contextData
     */
    public function __construct(
        string $message,
        string $errorCode = 'focus_session_conflict',
        array $contextData = [],
        int $httpStatus = 409
    ) {
        parent::__construct($message, $httpStatus);
        $this->errorCode = $errorCode;
        $this->contextData = $contextData;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContextData(): array
    {
        return $this->contextData;
    }
}
