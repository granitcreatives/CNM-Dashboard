<?php
declare(strict_types=1);

namespace CNM\Dashboard\Exceptions;

use Exception;

/**
 * Exception thrown when an action identity or idempotency key
 * is reused with conflicting scope, target student, tool, or payload.
 */
class ActionConflictException extends Exception {
    protected string $actionId;
    protected array $conflictDetails;

    public function __construct(string $message, string $actionId = '', array $conflictDetails = [], int $code = 409, ?\Throwable $previous = null) {
        parent::__construct($message, $code, $previous);
        $this->actionId = $actionId;
        $this->conflictDetails = $conflictDetails;
    }

    public function getActionId(): string {
        return $this->actionId;
    }

    public function getConflictDetails(): array {
        return $this->conflictDetails;
    }
}
