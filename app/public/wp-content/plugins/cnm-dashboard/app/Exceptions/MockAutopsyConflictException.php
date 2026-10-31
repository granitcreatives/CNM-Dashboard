<?php
declare(strict_types=1);

namespace CNM\Dashboard\Exceptions;

use RuntimeException;

/**
 * Thrown when a REFOCUS Mock Autopsy v1 mutation conflicts with authoritative server state:
 * - Stale autopsy `expected_version` (`version_conflict`)
 * - Stale canonical planner `expected_planner_revision` (`planner_revision_conflict`)
 * - Modified draft submitted under an `action_id` that already committed (`action_already_committed_modified_draft`)
 */
class MockAutopsyConflictException extends RuntimeException
{
    protected string $errorCode;
    /** @var array<string, mixed> */
    protected array $contextData;

    /**
     * @param array<string, mixed> $contextData
     */
    public function __construct(
        string $message,
        string $errorCode = 'mock_autopsy_conflict',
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

    public function getHttpStatus(): int
    {
        $code = (int) $this->getCode();
        return ($code >= 400 && $code < 600) ? $code : 409;
    }
}
