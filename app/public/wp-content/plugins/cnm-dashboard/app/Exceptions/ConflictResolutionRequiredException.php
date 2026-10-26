<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Exceptions;

use Exception;

/**
 * Exception thrown when an import commit is attempted while ambiguous conflicts remain unresolved.
 */
class ConflictResolutionRequiredException extends Exception {
    protected array $unresolvedItems = [];

    public function __construct(string $message, array $unresolvedItems = [], int $code = 409) {
        parent::__construct($message, $code);
        $this->unresolvedItems = $unresolvedItems;
    }

    public function getUnresolvedItems(): array {
        return $this->unresolvedItems;
    }
}
